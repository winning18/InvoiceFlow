<?php
/**
 * InvoiceFlow - Country-to-Currency Detection
 * File: InvoiceFlow/includes/currency_helper.php
 * Used by the signup flow to set an account's default_currency from
 * the country the merchant selected.
 */

if (!function_exists('getCurrencyFromCountryCode')) {

    /**
     * Resolves an ISO 3166-1 alpha-2 country code to an ISO 4217 currency
     * code. This is a mock lookup covering a handful of countries so the
     * signup flow has something to call today.
     *
     * TODO: replace the body with a real lookup — either a full
     * country->currency table, or a call to a geo/IP API such as
     * ipdata.co (GET https://api.ipdata.co/{ip}?api-key=...  ->
     * response.currency.code), keeping this same signature so callers
     * don't need to change.
     *
     * @param string $countryCode ISO 3166-1 alpha-2, e.g. "GH", "US".
     * @return string ISO 4217 currency code. Falls back to 'USD' for any
     *                code not in the mock table, matching the schema
     *                default on invoices.currency / settings.default_currency.
     */
    function getCurrencyFromCountryCode(string $countryCode): string {
        static $mock = [
            'GH' => 'GHS',
            'NG' => 'NGN',
            'US' => 'USD',
            'GB' => 'GBP',
            'KE' => 'KES',
        ];

        $countryCode = strtoupper(trim($countryCode));

        return $mock[$countryCode] ?? 'USD';
    }

}

if (!function_exists('detectCountryCodeFromIp')) {

    /**
     * Resolves a visitor's IP to an ISO 3166-1 alpha-2 country code.
     * This is a mock — it always returns the fallback. Local/dev IPs
     * (127.0.0.1, ::1, private ranges) have no geo data anyway, so a real
     * implementation needs this same fallback path regardless.
     *
     * TODO: replace the body with a real geo-IP lookup, e.g. ipdata.co:
     *   GET https://api.ipdata.co/{$ip}?api-key={IPDATA_API_KEY}
     *   -> response.country_code
     * Keep the signature the same so callers don't need to change.
     *
     * @param string|null $ip Visitor IP, typically $_SERVER['REMOTE_ADDR'].
     * @return string ISO 3166-1 alpha-2 country code, e.g. "US".
     */
    function detectCountryCodeFromIp(?string $ip): string {
        $fallback = 'US';

        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $fallback;
        }

        // Real lookup goes here once an ipdata (or similar) API key is configured.
        return $fallback;
    }

}

if (!function_exists('getCurrencySymbolMap')) {

    /**
     * code => display symbol, for the common/major currencies. Anything
     * outside this map isn't wrong — getCurrencySymbol() falls back to the
     * code itself — this just covers the ones worth a dedicated glyph.
     * Also exposed to JS (see invoices/create.php, guest/create.php) via
     * json_encode() so the live currency-switcher doesn't duplicate this list.
     *
     * @return array<string,string>
     */
    function getCurrencySymbolMap(): array {
        return [
            'USD' => '$',    'EUR' => '€',    'GBP' => '£',    'JPY' => '¥',
            'CNY' => '¥',    'INR' => '₹',    'KRW' => '₩',    'VND' => '₫',
            'THB' => '฿',    'PHP' => '₱',    'ILS' => '₪',    'TRY' => '₺',
            'UAH' => '₴',    'PLN' => 'zł',   'CZK' => 'Kč',   'HUF' => 'Ft',
            'RUB' => '₽',    'PKR' => '₨',    'BDT' => '৳',    'LKR' => 'Rs',
            'NPR' => 'Rs',   'KHR' => '៛',    'LAK' => '₭',    'MNT' => '₮',
            'AFN' => '؋',    'IRR' => '﷼',    'IQD' => 'ع.د',  'SAR' => 'ر.س',
            'AED' => 'د.إ',  'QAR' => 'ر.ق',  'KWD' => 'د.ك',  'BHD' => '.د.ب',
            'OMR' => 'ر.ع.', 'JOD' => 'د.ا',  'EGP' => 'ج.م',  'MAD' => 'د.م.',
            'NGN' => '₦',    'GHS' => 'GH₵',  'KES' => 'KSh',  'UGX' => 'USh',
            'TZS' => 'TSh',  'ZAR' => 'R',    'ETB' => 'Br',   'XOF' => 'CFA',
            'XAF' => 'FCFA', 'ZMW' => 'ZK',   'RWF' => 'FRw',  'MZN' => 'MT',
            'AOA' => 'Kz',   'CAD' => 'CA$',  'AUD' => 'A$',   'NZD' => 'NZ$',
            'SGD' => 'S$',   'HKD' => 'HK$',  'TWD' => 'NT$',  'MYR' => 'RM',
            'IDR' => 'Rp',   'BRL' => 'R$',   'MXN' => 'MX$',  'ARS' => 'AR$',
            'CLP' => 'CL$',  'COP' => 'CO$',  'PEN' => 'S/',   'UYU' => '$U',
            'CHF' => 'CHF',  'SEK' => 'kr',   'NOK' => 'kr',   'DKK' => 'kr',
            'ISK' => 'kr',   'RON' => 'lei',  'BGN' => 'лв',   'RSD' => 'дин',
            'GEL' => '₾',    'AMD' => '֏',    'AZN' => '₼',    'KZT' => '₸',
            'UZS' => "so'm", 'BYN' => 'Br',   'MDL' => 'L',    'ALL' => 'L',
        ];
    }

}

if (!function_exists('getCurrencySymbol')) {

    /**
     * Display symbol for a currency code, for formatCurrency(). Falls back
     * to "CODE " for anything outside getCurrencySymbolMap() — unambiguous
     * rather than silently wrong.
     */
    function getCurrencySymbol(string $currencyCode): string {
        $currencyCode = strtoupper(trim($currencyCode));
        $symbols      = getCurrencySymbolMap();

        return $symbols[$currencyCode] ?? ($currencyCode . ' ');
    }

}

if (!function_exists('getCurrencyOptions')) {

    /**
     * Shared currency dropdown list — single source of truth for
     * settings/index.php's account default, invoices/create.php's, and
     * guest/create.php's per-invoice selectors, so they never drift out of
     * sync. Covers all active ISO 4217 currencies.
     *
     * @return array<string,string> currency code => display label.
     */
    function getCurrencyOptions(): array {
        return [
            'AED' => 'AED — UAE Dirham', 'AFN' => 'AFN — Afghan Afghani', 'ALL' => 'ALL — Albanian Lek',
            'AMD' => 'AMD — Armenian Dram', 'ANG' => 'ANG — Netherlands Antillean Guilder', 'AOA' => 'AOA — Angolan Kwanza',
            'ARS' => 'ARS — Argentine Peso', 'AUD' => 'AUD — Australian Dollar', 'AWG' => 'AWG — Aruban Florin',
            'AZN' => 'AZN — Azerbaijani Manat', 'BAM' => 'BAM — Bosnia-Herzegovina Convertible Mark', 'BBD' => 'BBD — Barbadian Dollar',
            'BDT' => 'BDT — Bangladeshi Taka', 'BGN' => 'BGN — Bulgarian Lev', 'BHD' => 'BHD — Bahraini Dinar',
            'BIF' => 'BIF — Burundian Franc', 'BMD' => 'BMD — Bermudian Dollar', 'BND' => 'BND — Brunei Dollar',
            'BOB' => 'BOB — Bolivian Boliviano', 'BRL' => 'BRL — Brazilian Real', 'BSD' => 'BSD — Bahamian Dollar',
            'BTN' => 'BTN — Bhutanese Ngultrum', 'BWP' => 'BWP — Botswanan Pula', 'BYN' => 'BYN — Belarusian Ruble',
            'BZD' => 'BZD — Belize Dollar', 'CAD' => 'CAD — Canadian Dollar', 'CDF' => 'CDF — Congolese Franc',
            'CHF' => 'CHF — Swiss Franc', 'CLP' => 'CLP — Chilean Peso', 'CNY' => 'CNY — Chinese Yuan',
            'COP' => 'COP — Colombian Peso', 'CRC' => 'CRC — Costa Rican Colón', 'CUP' => 'CUP — Cuban Peso',
            'CVE' => 'CVE — Cape Verdean Escudo', 'CZK' => 'CZK — Czech Koruna', 'DJF' => 'DJF — Djiboutian Franc',
            'DKK' => 'DKK — Danish Krone', 'DOP' => 'DOP — Dominican Peso', 'DZD' => 'DZD — Algerian Dinar',
            'EGP' => 'EGP — Egyptian Pound', 'ERN' => 'ERN — Eritrean Nakfa', 'ETB' => 'ETB — Ethiopian Birr',
            'EUR' => 'EUR — Euro', 'FJD' => 'FJD — Fijian Dollar', 'GBP' => 'GBP — British Pound',
            'GEL' => 'GEL — Georgian Lari', 'GHS' => 'GHS — Ghanaian Cedi', 'GMD' => 'GMD — Gambian Dalasi',
            'GNF' => 'GNF — Guinean Franc', 'GTQ' => 'GTQ — Guatemalan Quetzal', 'GYD' => 'GYD — Guyanaese Dollar',
            'HKD' => 'HKD — Hong Kong Dollar', 'HNL' => 'HNL — Honduran Lempira', 'HRK' => 'HRK — Croatian Kuna',
            'HTG' => 'HTG — Haitian Gourde', 'HUF' => 'HUF — Hungarian Forint', 'IDR' => 'IDR — Indonesian Rupiah',
            'ILS' => 'ILS — Israeli New Shekel', 'INR' => 'INR — Indian Rupee', 'IQD' => 'IQD — Iraqi Dinar',
            'IRR' => 'IRR — Iranian Rial', 'ISK' => 'ISK — Icelandic Króna', 'JMD' => 'JMD — Jamaican Dollar',
            'JOD' => 'JOD — Jordanian Dinar', 'JPY' => 'JPY — Japanese Yen', 'KES' => 'KES — Kenyan Shilling',
            'KGS' => 'KGS — Kyrgystani Som', 'KHR' => 'KHR — Cambodian Riel', 'KMF' => 'KMF — Comorian Franc',
            'KRW' => 'KRW — South Korean Won', 'KWD' => 'KWD — Kuwaiti Dinar', 'KYD' => 'KYD — Cayman Islands Dollar',
            'KZT' => 'KZT — Kazakhstani Tenge', 'LAK' => 'LAK — Laotian Kip', 'LBP' => 'LBP — Lebanese Pound',
            'LKR' => 'LKR — Sri Lankan Rupee', 'LRD' => 'LRD — Liberian Dollar', 'LSL' => 'LSL — Lesotho Loti',
            'LYD' => 'LYD — Libyan Dinar', 'MAD' => 'MAD — Moroccan Dirham', 'MDL' => 'MDL — Moldovan Leu',
            'MGA' => 'MGA — Malagasy Ariary', 'MKD' => 'MKD — Macedonian Denar', 'MMK' => 'MMK — Myanmar Kyat',
            'MNT' => 'MNT — Mongolian Tugrik', 'MOP' => 'MOP — Macanese Pataca', 'MRU' => 'MRU — Mauritanian Ouguiya',
            'MUR' => 'MUR — Mauritian Rupee', 'MVR' => 'MVR — Maldivian Rufiyaa', 'MWK' => 'MWK — Malawian Kwacha',
            'MXN' => 'MXN — Mexican Peso', 'MYR' => 'MYR — Malaysian Ringgit', 'MZN' => 'MZN — Mozambican Metical',
            'NAD' => 'NAD — Namibian Dollar', 'NGN' => 'NGN — Nigerian Naira', 'NIO' => 'NIO — Nicaraguan Córdoba',
            'NOK' => 'NOK — Norwegian Krone', 'NPR' => 'NPR — Nepalese Rupee', 'NZD' => 'NZD — New Zealand Dollar',
            'OMR' => 'OMR — Omani Rial', 'PAB' => 'PAB — Panamanian Balboa', 'PEN' => 'PEN — Peruvian Sol',
            'PGK' => 'PGK — Papua New Guinean Kina', 'PHP' => 'PHP — Philippine Peso', 'PKR' => 'PKR — Pakistani Rupee',
            'PLN' => 'PLN — Polish Złoty', 'PYG' => 'PYG — Paraguayan Guarani', 'QAR' => 'QAR — Qatari Rial',
            'RON' => 'RON — Romanian Leu', 'RSD' => 'RSD — Serbian Dinar', 'RUB' => 'RUB — Russian Ruble',
            'RWF' => 'RWF — Rwandan Franc', 'SAR' => 'SAR — Saudi Riyal', 'SBD' => 'SBD — Solomon Islands Dollar',
            'SCR' => 'SCR — Seychellois Rupee', 'SDG' => 'SDG — Sudanese Pound', 'SEK' => 'SEK — Swedish Krona',
            'SGD' => 'SGD — Singapore Dollar', 'SLE' => 'SLE — Sierra Leonean Leone', 'SOS' => 'SOS — Somali Shilling',
            'SRD' => 'SRD — Surinamese Dollar', 'SSP' => 'SSP — South Sudanese Pound', 'SZL' => 'SZL — Eswatini Lilangeni',
            'THB' => 'THB — Thai Baht', 'TJS' => 'TJS — Tajikistani Somoni', 'TMT' => 'TMT — Turkmenistani Manat',
            'TND' => 'TND — Tunisian Dinar', 'TOP' => 'TOP — Tongan Paʻanga', 'TRY' => 'TRY — Turkish Lira',
            'TTD' => 'TTD — Trinidad & Tobago Dollar', 'TWD' => 'TWD — New Taiwan Dollar', 'TZS' => 'TZS — Tanzanian Shilling',
            'UAH' => 'UAH — Ukrainian Hryvnia', 'UGX' => 'UGX — Ugandan Shilling', 'USD' => 'USD — US Dollar',
            'UYU' => 'UYU — Uruguayan Peso', 'UZS' => 'UZS — Uzbekistani Som', 'VES' => 'VES — Venezuelan Bolívar',
            'VND' => 'VND — Vietnamese Dong', 'VUV' => 'VUV — Vanuatu Vatu', 'WST' => 'WST — Samoan Tala',
            'XAF' => 'XAF — Central African CFA Franc', 'XCD' => 'XCD — East Caribbean Dollar', 'XOF' => 'XOF — West African CFA Franc',
            'XPF' => 'XPF — CFP Franc', 'YER' => 'YER — Yemeni Rial', 'ZAR' => 'ZAR — South African Rand',
            'ZMW' => 'ZMW — Zambian Kwacha', 'ZWL' => 'ZWL — Zimbabwean Dollar',
        ];
    }

}
