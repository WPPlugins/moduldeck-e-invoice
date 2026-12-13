<?php
defined('ABSPATH') || exit;

/**
 * ZUGFeRD 2.0 / XRechnung 3.0 XML-Generator
 * Nutzt horstoeko/zugferd (MIT-Lizenz) als Engine
 * Fallback: Eigene CII-XML-Generierung für Basis-Profil
 */
class MDEI_ZUGFeRD_Generator {

    /** Pflicht-Begründung (BT-120) bei Steuerkategorie E für Kleinunternehmer */
    private const SMALL_BUSINESS_REASON = 'Gemäß § 19 UStG wird keine Umsatzsteuer berechnet.';

    /**
     * ZUGFeRD-XML generieren (CII D16B Format)
     */
    public function generate(MDEI_Invoice $invoice, WC_Order $order): string {
        $autoload = MDEI_PLUGIN_DIR . 'vendor/autoload.php';
        if (file_exists($autoload)) {
            require_once $autoload;
        }

        // Versuche horstoeko/zugferd zu nutzen
        if (class_exists('\horstoeko\zugferd\ZugferdDocumentBuilder')) {
            return $this->generate_with_horstoeko($invoice, $order);
        }

        // Fallback: Eigene CII-XML-Generierung
        return $this->generate_cii_xml($invoice, $order);
    }

    /**
     * Generierung via horstoeko/zugferd Library
     *
     * @param MDEI_Invoice $invoice Rechnung, aus der das XML erzeugt wird
     * @param WC_Order   $order   Zugehörige WooCommerce-Bestellung
     * @param int|null   $profile Profil-Konstante der Bibliothek, null = Einstellung des Plugins
     * @return string CII-XML als String
     * @throws \Exception Wenn die Bibliothek das Dokument nicht erzeugen kann
     */
    private function generate_with_horstoeko(MDEI_Invoice $invoice, WC_Order $order, ?int $profile = null): string {
        $profile = $profile ?? $this->get_horstoeko_profile();
        $company = MDEI_Settings::get_company_data();

        $builder = \horstoeko\zugferd\ZugferdDocumentBuilder::CreateNew($profile);

        // XRechnung verlangt einen Geschäftsprozess (BT-23)
        if ($profile === \horstoeko\zugferd\ZugferdProfiles::PROFILE_XRECHNUNG_3) {
            $builder->setDocumentBusinessProcess('urn:fdc:peppol.eu:2017:poacc:billing:01:1.0');
        }

        // Dokumentinfo
        $builder->setDocumentInformation(
            $invoice->get_invoice_number(),
            $invoice->get_invoice_type() === 'cancellation' ? '381' : '380',
            new \DateTime($invoice->get_invoice_date()),
            'EUR'
        );

        // Verkäufer
        $builder->setDocumentSeller($company['name']);
        $builder->addDocumentSellerTaxRegistration('VA', $company['vat_id']);
        if ($company['tax_number']) {
            $builder->addDocumentSellerTaxRegistration('FC', $company['tax_number']);
        }
        $builder->setDocumentSellerAddress(
            $company['address'],
            '',
            '',
            $company['zip'],
            $company['city'],
            $company['country']
        );
        $builder->setDocumentSellerContact(
            $company['name'],
            '',
            $company['phone'],
            '',
            $company['email']
        );

        // Elektronische Adresse des Verkäufers (BT-34), "EM" = E-Mail
        if ($company['email'] !== '') {
            $builder->setDocumentSellerCommunication('EM', $company['email']);
        }

        // Käufer
        $buyer_name = $order->get_billing_company() ?: trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        $builder->setDocumentBuyer($buyer_name);
        $builder->setDocumentBuyerAddress(
            $order->get_billing_address_1(),
            $order->get_billing_address_2(),
            '',
            $order->get_billing_postcode(),
            $order->get_billing_city(),
            $order->get_billing_country()
        );

        // Elektronische Adresse des Käufers (BT-49)
        if ($order->get_billing_email() !== '') {
            $builder->setDocumentBuyerCommunication('EM', $order->get_billing_email());
        }

        // Lieferdatum (Leistungsdatum) = Rechnungsdatum, vermeidet leeres Lieferelement
        $builder->setDocumentSupplyChainEvent(new \DateTime($invoice->get_invoice_date()));

        // Zahlungsangaben (BG-16): Überweisung auf das Konto des Verkäufers
        if ($company['iban'] !== '') {
            $builder->addDocumentPaymentMean(
                '58',
                null,
                null,
                null,
                null,
                null,
                preg_replace('/\s+/', '', $company['iban']),
                $company['name'],
                null,
                $company['bic'] !== '' ? preg_replace('/\s+/', '', $company['bic']) : null
            );
        }

        // Zahlungsbedingungen
        $builder->addDocumentPaymentTerm('Zahlbar sofort nach Erhalt der Rechnung.');
        $builder->setDocumentBuyerReference($order->get_order_number());

        // Positionen
        $line_id = 1;
        foreach ($order->get_items() as $item) {
            $qty = $item->get_quantity();
            $line_net = (float) $item->get_total();
            $line_tax = (float) $item->get_total_tax();
            $unit_price = $qty > 0 ? $line_net / $qty : 0;
            $tax_percent = $line_net > 0 ? round(($line_tax / $line_net) * 100, 2) : 19.0;

            if (MDEI_Settings::is_kleinunternehmer()) {
                $tax_percent = 0;
                $line_tax = 0;
            }

            $tax_category = $this->get_tax_category_code($tax_percent);

            $builder->addNewPosition((string) $line_id);
            $builder->setDocumentPositionProductDetails($item->get_name());
            $builder->setDocumentPositionNetPrice($unit_price);
            $builder->setDocumentPositionQuantity($qty, 'C62');
            $builder->addDocumentPositionTax($tax_category, 'VAT', $tax_percent);
            $builder->setDocumentPositionLineSummation($line_net);
            $line_id++;
        }

        // Versandkosten als Position
        foreach ($order->get_shipping_methods() as $shipping) {
            $ship_total = (float) $shipping->get_total();
            $ship_tax = (float) $shipping->get_total_tax();
            $ship_tax_rate = $ship_total > 0 ? round(($ship_tax / $ship_total) * 100, 2) : 19.0;

            if (MDEI_Settings::is_kleinunternehmer()) {
                $ship_tax_rate = 0;
            }

            $ship_cat_code = $this->get_tax_category_code($ship_tax_rate);

            $builder->addNewPosition((string) $line_id);
            $builder->setDocumentPositionProductDetails('Versand: ' . $shipping->get_name());
            $builder->setDocumentPositionNetPrice($ship_total);
            $builder->setDocumentPositionQuantity(1, 'C62');
            $builder->addDocumentPositionTax($ship_cat_code, 'VAT', $ship_tax_rate);
            $builder->setDocumentPositionLineSummation($ship_total);
            $line_id++;
        }

        // Gesamtsummen
        $total_net = abs($invoice->get_total_net());
        $total_tax = abs($invoice->get_total_tax());
        $total_gross = abs($invoice->get_total_gross());

        $builder->setDocumentSummation(
            $total_gross,  // grandTotalAmount
            $total_gross,  // duePayableAmount
            $total_net,    // lineTotalAmount
            0,             // chargeTotalAmount
            0,             // allowanceTotalAmount
            $total_net,    // taxBasisTotalAmount
            $total_tax     // taxTotalAmount
        );

        // Steuerzusammenfassung
        if (MDEI_Settings::is_kleinunternehmer()) {
            $builder->addDocumentTax('E', 'VAT', $total_net, 0, 0, self::SMALL_BUSINESS_REASON);
        } else {
            // Steuerbasis pro Steuersatz korrekt berechnen
            $tax_groups = [];
            foreach ($order->get_items() as $item) {
                $line_net = (float) $item->get_total();
                $line_tax = (float) $item->get_total_tax();
                $rate = $line_net > 0 ? round(($line_tax / $line_net) * 100, 2) : 19.0;
                $rate_key = number_format($rate, 2, '.', '');
                if (!isset($tax_groups[$rate_key])) {
                    $tax_groups[$rate_key] = ['basis' => 0.0, 'tax' => 0.0];
                }
                $tax_groups[$rate_key]['basis'] += $line_net;
                $tax_groups[$rate_key]['tax'] += $line_tax;
            }
            foreach ($order->get_shipping_methods() as $shipping) {
                $ship_net = (float) $shipping->get_total();
                $ship_tax = (float) $shipping->get_total_tax();
                $rate = $ship_net > 0 ? round(($ship_tax / $ship_net) * 100, 2) : 19.0;
                $rate_key = number_format($rate, 2, '.', '');
                if (!isset($tax_groups[$rate_key])) {
                    $tax_groups[$rate_key] = ['basis' => 0.0, 'tax' => 0.0];
                }
                $tax_groups[$rate_key]['basis'] += $ship_net;
                $tax_groups[$rate_key]['tax'] += $ship_tax;
            }
            foreach ($tax_groups as $rate_key => $group) {
                // Kategorie passend zum Steuersatz (S = Regelsteuer, Z = Nullsatz)
                $builder->addDocumentTax(
                    $this->get_tax_category_code((float) $rate_key),
                    'VAT',
                    abs($group['basis']),
                    abs($group['tax']),
                    (float) $rate_key
                );
            }
        }

        return $builder->getContent();
    }

    /**
     * Fallback: CII-XML selbst generieren (EN16931 Comfort Profil)
     */
    private function generate_cii_xml(MDEI_Invoice $invoice, WC_Order $order): string {
        $company = MDEI_Settings::get_company_data();
        $buyer_name = $order->get_billing_company() ?: trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        $date = gmdate('Ymd', strtotime($invoice->get_invoice_date()));
        $type_code = $invoice->get_invoice_type() === 'cancellation' ? '381' : '380';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"';
        $xml .= ' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"';
        $xml .= ' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100"';
        $xml .= ' xmlns:qdt="urn:un:unece:uncefact:data:standard:QualifiedDataType:100">' . "\n";

        // Kontext
        $xml .= '<rsm:ExchangedDocumentContext>';
        $xml .= '<ram:GuidelineSpecifiedDocumentContextParameter>';
        $xml .= '<ram:ID>urn:cen.eu:en16931:2017</ram:ID>';
        $xml .= '</ram:GuidelineSpecifiedDocumentContextParameter>';
        $xml .= '</rsm:ExchangedDocumentContext>' . "\n";

        // Dokument-Header
        $xml .= '<rsm:ExchangedDocument>';
        $xml .= '<ram:ID>' . $this->xml_escape($invoice->get_invoice_number()) . '</ram:ID>';
        $xml .= '<ram:TypeCode>' . $type_code . '</ram:TypeCode>';
        $xml .= '<ram:IssueDateTime><udt:DateTimeString format="102">' . $date . '</udt:DateTimeString></ram:IssueDateTime>';
        $xml .= '</rsm:ExchangedDocument>' . "\n";

        // Transaktion
        $xml .= '<rsm:SupplyChainTradeTransaction>' . "\n";

        // Positionen
        $line_id = 1;
        foreach ($order->get_items() as $item) {
            $qty = $item->get_quantity();
            $line_net = (float) $item->get_total();
            $unit_price = $qty > 0 ? $line_net / $qty : 0;
            $line_tax = (float) $item->get_total_tax();
            $tax_percent = $line_net > 0 ? round(($line_tax / $line_net) * 100, 2) : 19.0;

            $xml .= '<ram:IncludedSupplyChainTradeLineItem>';
            $xml .= '<ram:AssociatedDocumentLineDocument><ram:LineID>' . $line_id . '</ram:LineID></ram:AssociatedDocumentLineDocument>';
            $xml .= '<ram:SpecifiedTradeProduct><ram:Name>' . $this->xml_escape($item->get_name()) . '</ram:Name></ram:SpecifiedTradeProduct>';
            $xml .= '<ram:SpecifiedLineTradeAgreement>';
            $xml .= '<ram:NetPriceProductTradePrice><ram:ChargeAmount>' . number_format($unit_price, 2, '.', '') . '</ram:ChargeAmount></ram:NetPriceProductTradePrice>';
            $xml .= '</ram:SpecifiedLineTradeAgreement>';
            $xml .= '<ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="C62">' . $qty . '</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>';
            $is_klein = MDEI_Settings::is_kleinunternehmer();
            if ($is_klein) {
                $tax_percent = 0;
            }
            $line_cat_code = $is_klein ? 'E' : 'S';

            $xml .= '<ram:SpecifiedLineTradeSettlement>';
            $xml .= '<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>' . $line_cat_code . '</ram:CategoryCode><ram:RateApplicablePercent>' . number_format($tax_percent, 2, '.', '') . '</ram:RateApplicablePercent></ram:ApplicableTradeTax>';
            $xml .= '<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>' . number_format($line_net, 2, '.', '') . '</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation>';
            $xml .= '</ram:SpecifiedLineTradeSettlement>';
            $xml .= '</ram:IncludedSupplyChainTradeLineItem>' . "\n";
            $line_id++;
        }

        // Versandkosten als Position (EN 16931: Summe der Positionen muss LineTotalAmount entsprechen)
        foreach ($order->get_shipping_methods() as $shipping) {
            $ship_net = (float) $shipping->get_total();
            $ship_tax = (float) $shipping->get_total_tax();
            $ship_rate = $ship_net > 0 ? round(($ship_tax / $ship_net) * 100, 2) : 19.0;

            $is_klein_ship = MDEI_Settings::is_kleinunternehmer();
            if ($is_klein_ship) {
                $ship_rate = 0;
            }
            $ship_cat = $is_klein_ship ? 'E' : 'S';

            $xml .= '<ram:IncludedSupplyChainTradeLineItem>';
            $xml .= '<ram:AssociatedDocumentLineDocument><ram:LineID>' . $line_id . '</ram:LineID></ram:AssociatedDocumentLineDocument>';
            $xml .= '<ram:SpecifiedTradeProduct><ram:Name>' . $this->xml_escape('Versand: ' . $shipping->get_name()) . '</ram:Name></ram:SpecifiedTradeProduct>';
            $xml .= '<ram:SpecifiedLineTradeAgreement>';
            $xml .= '<ram:NetPriceProductTradePrice><ram:ChargeAmount>' . number_format($ship_net, 2, '.', '') . '</ram:ChargeAmount></ram:NetPriceProductTradePrice>';
            $xml .= '</ram:SpecifiedLineTradeAgreement>';
            $xml .= '<ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="C62">1</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>';
            $xml .= '<ram:SpecifiedLineTradeSettlement>';
            $xml .= '<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:CategoryCode>' . $ship_cat . '</ram:CategoryCode><ram:RateApplicablePercent>' . number_format($ship_rate, 2, '.', '') . '</ram:RateApplicablePercent></ram:ApplicableTradeTax>';
            $xml .= '<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>' . number_format($ship_net, 2, '.', '') . '</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation>';
            $xml .= '</ram:SpecifiedLineTradeSettlement>';
            $xml .= '</ram:IncludedSupplyChainTradeLineItem>' . "\n";
            $line_id++;
        }

        // Handelsparteien
        $xml .= '<ram:ApplicableHeaderTradeAgreement>';
        $xml .= '<ram:SellerTradeParty>';
        $xml .= '<ram:Name>' . $this->xml_escape($company['name']) . '</ram:Name>';
        $xml .= '<ram:PostalTradeAddress>';
        $xml .= '<ram:PostcodeCode>' . $this->xml_escape($company['zip']) . '</ram:PostcodeCode>';
        $xml .= '<ram:LineOne>' . $this->xml_escape($company['address']) . '</ram:LineOne>';
        $xml .= '<ram:CityName>' . $this->xml_escape($company['city']) . '</ram:CityName>';
        $xml .= '<ram:CountryID>' . $this->xml_escape($company['country']) . '</ram:CountryID>';
        $xml .= '</ram:PostalTradeAddress>';
        if ($company['vat_id']) {
            $xml .= '<ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">' . $this->xml_escape($company['vat_id']) . '</ram:ID></ram:SpecifiedTaxRegistration>';
        }
        if ($company['tax_number']) {
            $xml .= '<ram:SpecifiedTaxRegistration><ram:ID schemeID="FC">' . $this->xml_escape($company['tax_number']) . '</ram:ID></ram:SpecifiedTaxRegistration>';
        }
        $xml .= '</ram:SellerTradeParty>';

        $xml .= '<ram:BuyerTradeParty>';
        $xml .= '<ram:Name>' . $this->xml_escape($buyer_name) . '</ram:Name>';
        $xml .= '<ram:PostalTradeAddress>';
        $xml .= '<ram:PostcodeCode>' . $this->xml_escape($order->get_billing_postcode()) . '</ram:PostcodeCode>';
        $xml .= '<ram:LineOne>' . $this->xml_escape($order->get_billing_address_1()) . '</ram:LineOne>';
        $xml .= '<ram:CityName>' . $this->xml_escape($order->get_billing_city()) . '</ram:CityName>';
        $xml .= '<ram:CountryID>' . $this->xml_escape($order->get_billing_country()) . '</ram:CountryID>';
        $xml .= '</ram:PostalTradeAddress>';
        $xml .= '</ram:BuyerTradeParty>';
        $xml .= '<ram:BuyerOrderReferencedDocument><ram:IssuerAssignedID>' . $this->xml_escape($order->get_order_number()) . '</ram:IssuerAssignedID></ram:BuyerOrderReferencedDocument>';

        // BT-25: Storno-Referenz zur Originalrechnung (Pflicht bei TypeCode 381)
        if ($invoice->get_invoice_type() === 'cancellation') {
            $original = MDEI_Invoice::get_by_order_id($order->get_id(), 'invoice');
            if ($original) {
                $xml .= '<ram:InvoiceReferencedDocument><ram:IssuerAssignedID>' . $this->xml_escape($original->get_invoice_number()) . '</ram:IssuerAssignedID></ram:InvoiceReferencedDocument>';
            }
        }

        $xml .= '</ram:ApplicableHeaderTradeAgreement>' . "\n";

        // Lieferung (BT-72: Actual delivery date – Pflicht nach EN 16931)
        $xml .= '<ram:ApplicableHeaderTradeDelivery>';
        $xml .= '<ram:ActualDeliverySupplyChainEvent>';
        $xml .= '<ram:OccurrenceDateTime><udt:DateTimeString format="102">' . $date . '</udt:DateTimeString></ram:OccurrenceDateTime>';
        $xml .= '</ram:ActualDeliverySupplyChainEvent>';
        $xml .= '</ram:ApplicableHeaderTradeDelivery>' . "\n";

        // Abrechnung
        $total_net = abs($invoice->get_total_net());
        $total_tax = abs($invoice->get_total_tax());
        $total_gross = abs($invoice->get_total_gross());

        $xml .= '<ram:ApplicableHeaderTradeSettlement>';
        $xml .= '<ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>';

        if (MDEI_Settings::is_kleinunternehmer()) {
            // Kleinunternehmer: CategoryCode E (Exempt), Rate 0%
            $xml .= '<ram:ApplicableTradeTax>';
            $xml .= '<ram:CalculatedAmount>0.00</ram:CalculatedAmount>';
            $xml .= '<ram:TypeCode>VAT</ram:TypeCode>';
            $xml .= '<ram:BasisAmount>' . number_format($total_net, 2, '.', '') . '</ram:BasisAmount>';
            $xml .= '<ram:CategoryCode>E</ram:CategoryCode>';
            $xml .= '<ram:RateApplicablePercent>0.00</ram:RateApplicablePercent>';
            $xml .= '<ram:ExemptionReason>Kein Ausweis von Umsatzsteuer, da Kleinunternehmer gem. § 19 UStG</ram:ExemptionReason>';
            $xml .= '</ram:ApplicableTradeTax>';
        } else {
            // Steuer nach Steuersatz gruppiert aufschlüsseln
            $tax_groups = [];
            foreach ($order->get_items() as $item) {
                $line_net = (float) $item->get_total();
                $line_tax = (float) $item->get_total_tax();
                $rate = $line_net > 0 ? round(($line_tax / $line_net) * 100, 2) : 19.0;
                $rate_key = number_format($rate, 2, '.', '');
                if (!isset($tax_groups[$rate_key])) {
                    $tax_groups[$rate_key] = ['basis' => 0.0, 'tax' => 0.0];
                }
                $tax_groups[$rate_key]['basis'] += $line_net;
                $tax_groups[$rate_key]['tax'] += $line_tax;
            }
            foreach ($order->get_shipping_methods() as $shipping) {
                $ship_net = (float) $shipping->get_total();
                $ship_tax = (float) $shipping->get_total_tax();
                $rate = $ship_net > 0 ? round(($ship_tax / $ship_net) * 100, 2) : 19.0;
                $rate_key = number_format($rate, 2, '.', '');
                if (!isset($tax_groups[$rate_key])) {
                    $tax_groups[$rate_key] = ['basis' => 0.0, 'tax' => 0.0];
                }
                $tax_groups[$rate_key]['basis'] += $ship_net;
                $tax_groups[$rate_key]['tax'] += $ship_tax;
            }
            foreach ($tax_groups as $rate_key => $group) {
                $xml .= '<ram:ApplicableTradeTax>';
                $xml .= '<ram:CalculatedAmount>' . number_format(abs($group['tax']), 2, '.', '') . '</ram:CalculatedAmount>';
                $xml .= '<ram:TypeCode>VAT</ram:TypeCode>';
                $xml .= '<ram:BasisAmount>' . number_format(abs($group['basis']), 2, '.', '') . '</ram:BasisAmount>';
                $xml .= '<ram:CategoryCode>S</ram:CategoryCode>';
                $xml .= '<ram:RateApplicablePercent>' . $rate_key . '</ram:RateApplicablePercent>';
                $xml .= '</ram:ApplicableTradeTax>';
            }
        }
        $xml .= '<ram:SpecifiedTradePaymentTerms><ram:Description>Zahlbar sofort nach Erhalt der Rechnung.</ram:Description></ram:SpecifiedTradePaymentTerms>';
        $xml .= '<ram:SpecifiedTradeSettlementHeaderMonetarySummation>';
        $xml .= '<ram:LineTotalAmount>' . number_format($total_net, 2, '.', '') . '</ram:LineTotalAmount>';
        $xml .= '<ram:TaxBasisTotalAmount>' . number_format($total_net, 2, '.', '') . '</ram:TaxBasisTotalAmount>';
        $xml .= '<ram:TaxTotalAmount currencyID="EUR">' . number_format($total_tax, 2, '.', '') . '</ram:TaxTotalAmount>';
        $xml .= '<ram:GrandTotalAmount>' . number_format($total_gross, 2, '.', '') . '</ram:GrandTotalAmount>';
        $xml .= '<ram:DuePayableAmount>' . number_format($total_gross, 2, '.', '') . '</ram:DuePayableAmount>';
        $xml .= '</ram:SpecifiedTradeSettlementHeaderMonetarySummation>';
        $xml .= '</ram:ApplicableHeaderTradeSettlement>' . "\n";

        $xml .= '</rsm:SupplyChainTradeTransaction>' . "\n";
        $xml .= '</rsm:CrossIndustryInvoice>';

        return $xml;
    }

    /**
     * XRechnung generieren (reines XML, kein PDF-Wrapper)
     */
    public function generate_xrechnung(MDEI_Invoice $invoice, WC_Order $order): string {
        $autoload = MDEI_PLUGIN_DIR . 'vendor/autoload.php';
        if (file_exists($autoload)) {
            require_once $autoload;
        }

        // Bevorzugt über die Bibliothek mit dem Profil XRechnung 3.0
        if (class_exists('\horstoeko\zugferd\ZugferdDocumentBuilder')) {
            try {
                return $this->generate_with_horstoeko(
                    $invoice,
                    $order,
                    \horstoeko\zugferd\ZugferdProfiles::PROFILE_XRECHNUNG_3
                );
            } catch (\Throwable $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('ModulDeck E-Invoice XRechnung-Fehler: ' . $e->getMessage());
                }
            }
        }

        // Fallback ohne Bibliothek: Basis-CII mit XRechnung-Guideline-ID (nicht vollständig validierbar)
        $xml = $this->generate_cii_xml($invoice, $order);
        // Guideline-ID auf XRechnung setzen
        return str_replace(
            'urn:cen.eu:en16931:2017',
            'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0',
            $xml
        );
    }

    /**
     * XML in Datei speichern
     */
    public function save_xml(MDEI_Invoice $invoice, string $xml_content): string {
        $year = gmdate('Y', strtotime($invoice->get_invoice_date()));
        $subdir = MDEI_Settings::get_invoice_storage_dir($invoice->get_invoice_number(), $year);

        $filename = sanitize_file_name($invoice->get_invoice_number() . '.xml');
        $filepath = $subdir . '/' . $filename;
        file_put_contents($filepath, $xml_content);
        return $filepath;
    }

    /**
     * XML in PDF/A-3 einbetten (ZUGFeRD Hybrid-Format)
     */
    public function embed_in_pdf(string $pdf_path, string $xml_path): bool {
        if (!file_exists($pdf_path) || !file_exists($xml_path)) {
            return false;
        }

        // Versuche horstoeko/zugferd PDF-Merger
        if (class_exists('\horstoeko\zugferd\ZugferdDocumentPdfMerger')) {
            try {
                // Die XMP-Schemadatei wird im Plugin-Paket als .xml ausgeliefert
                $xmp_xml = \horstoeko\zugferd\ZugferdSettings::getAssetDirectory() . DIRECTORY_SEPARATOR . 'facturx_extension_schema.xml';
                if (file_exists($xmp_xml)) {
                    \horstoeko\zugferd\ZugferdSettings::setXmpMetaDataFilename('facturx_extension_schema.xml');
                }

                $merger = new \horstoeko\zugferd\ZugferdDocumentPdfMerger($xml_path, $pdf_path);
                $merger->generateDocument();
                $merger->saveDocument($pdf_path);
                return true;
            } catch (\Throwable $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('ModulDeck E-Invoice ZUGFeRD PDF Merge Error: ' . $e->getMessage());
                }
            }
        }

        // Fallback: XML als separate Datei beibehalten (kein Embedding)
        return false;
    }

    /**
     * Profil-Einstellung auf die Konstanten der horstoeko-Bibliothek abbilden
     *
     * Die Zahlenwerte der Bibliothek ändern sich zwischen Versionen, deshalb
     * werden ausschließlich die benannten Konstanten verwendet.
     *
     * @return int Profil-Konstante aus \horstoeko\zugferd\ZugferdProfiles
     */
    private function get_horstoeko_profile(): int {
        $profile = MDEI_Settings::get_zugferd_profile();
        $map = [
            'minimum'   => \horstoeko\zugferd\ZugferdProfiles::PROFILE_MINIMUM,
            'basicwl'   => \horstoeko\zugferd\ZugferdProfiles::PROFILE_BASICWL,
            'basic'     => \horstoeko\zugferd\ZugferdProfiles::PROFILE_BASIC,
            'en16931'   => \horstoeko\zugferd\ZugferdProfiles::PROFILE_EN16931,
            'extended'  => \horstoeko\zugferd\ZugferdProfiles::PROFILE_EXTENDED,
            'xrechnung' => \horstoeko\zugferd\ZugferdProfiles::PROFILE_XRECHNUNG_3,
        ];
        // Fallback auf EN16931 (Comfort)
        return $map[$profile] ?? \horstoeko\zugferd\ZugferdProfiles::PROFILE_EN16931;
    }

    /**
     * Steuerkategorie (UNCL5305) zum Steuersatz bestimmen
     *
     * @param float $rate Steuersatz in Prozent
     * @return string E = befreit (Kleinunternehmer, mit Begründung), Z = Nullsatz, S = Steuersatz > 0
     */
    private function get_tax_category_code(float $rate): string {
        if ($rate <= 0) {
            return MDEI_Settings::is_kleinunternehmer() ? 'E' : 'Z';
        }
        if ($rate <= 7) return 'S'; // Standard reduced
        return 'S'; // Standard
    }

    private function xml_escape(string $value): string {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
