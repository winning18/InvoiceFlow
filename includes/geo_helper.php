<?php
/**
 * InvoiceFlow - Country / Dial Code / State Reference Data
 * File: InvoiceFlow/includes/geo_helper.php
 *
 * Single source of truth for every country, phone, state, and zip field
 * in the app. Country <option value> stays the full country NAME (not
 * ISO code) so it drops into the existing VARCHAR country columns
 * (customers.country, settings business_country, etc.) with no schema
 * change and no migration of already-stored rows — the ISO code and
 * dial code travel alongside as data-* attributes for JS to read.
 *
 * State coverage is intentionally partial: full lists for ~35 countries
 * where "state" is a small, stable, enumerable list (US, Canada, Nigeria,
 * Ghana, India, etc.). Everywhere else, getStatesForCountry() returns []
 * and callers fall back to a free-text state input — most countries
 * don't have a fixed, short subdivision list worth hardcoding.
 *
 * Zip/postal code is deliberately NOT a dropdown anywhere (the US alone
 * has ~41,000 ZIP codes) — getZipPlaceholder() just returns a
 * country-appropriate example for the input's placeholder text.
 */

if (!function_exists('getCountryOptions')) {

    /**
     * @return array<string,array{iso: string, dial: string}> country name => [iso, dial]
     */
    function getCountryOptions(): array {
        return [
            'Afghanistan' => ['iso' => 'AF', 'dial' => '+93'],
            'Albania' => ['iso' => 'AL', 'dial' => '+355'],
            'Algeria' => ['iso' => 'DZ', 'dial' => '+213'],
            'Andorra' => ['iso' => 'AD', 'dial' => '+376'],
            'Angola' => ['iso' => 'AO', 'dial' => '+244'],
            'Antigua and Barbuda' => ['iso' => 'AG', 'dial' => '+1268'],
            'Argentina' => ['iso' => 'AR', 'dial' => '+54'],
            'Armenia' => ['iso' => 'AM', 'dial' => '+374'],
            'Australia' => ['iso' => 'AU', 'dial' => '+61'],
            'Austria' => ['iso' => 'AT', 'dial' => '+43'],
            'Azerbaijan' => ['iso' => 'AZ', 'dial' => '+994'],
            'Bahamas' => ['iso' => 'BS', 'dial' => '+1242'],
            'Bahrain' => ['iso' => 'BH', 'dial' => '+973'],
            'Bangladesh' => ['iso' => 'BD', 'dial' => '+880'],
            'Barbados' => ['iso' => 'BB', 'dial' => '+1246'],
            'Belarus' => ['iso' => 'BY', 'dial' => '+375'],
            'Belgium' => ['iso' => 'BE', 'dial' => '+32'],
            'Belize' => ['iso' => 'BZ', 'dial' => '+501'],
            'Benin' => ['iso' => 'BJ', 'dial' => '+229'],
            'Bhutan' => ['iso' => 'BT', 'dial' => '+975'],
            'Bolivia' => ['iso' => 'BO', 'dial' => '+591'],
            'Bosnia and Herzegovina' => ['iso' => 'BA', 'dial' => '+387'],
            'Botswana' => ['iso' => 'BW', 'dial' => '+267'],
            'Brazil' => ['iso' => 'BR', 'dial' => '+55'],
            'Brunei' => ['iso' => 'BN', 'dial' => '+673'],
            'Bulgaria' => ['iso' => 'BG', 'dial' => '+359'],
            'Burkina Faso' => ['iso' => 'BF', 'dial' => '+226'],
            'Burundi' => ['iso' => 'BI', 'dial' => '+257'],
            'Cabo Verde' => ['iso' => 'CV', 'dial' => '+238'],
            'Cambodia' => ['iso' => 'KH', 'dial' => '+855'],
            'Cameroon' => ['iso' => 'CM', 'dial' => '+237'],
            'Canada' => ['iso' => 'CA', 'dial' => '+1'],
            'Central African Republic' => ['iso' => 'CF', 'dial' => '+236'],
            'Chad' => ['iso' => 'TD', 'dial' => '+235'],
            'Chile' => ['iso' => 'CL', 'dial' => '+56'],
            'China' => ['iso' => 'CN', 'dial' => '+86'],
            'Colombia' => ['iso' => 'CO', 'dial' => '+57'],
            'Comoros' => ['iso' => 'KM', 'dial' => '+269'],
            'Congo (DRC)' => ['iso' => 'CD', 'dial' => '+243'],
            'Congo (Republic)' => ['iso' => 'CG', 'dial' => '+242'],
            'Costa Rica' => ['iso' => 'CR', 'dial' => '+506'],
            'Croatia' => ['iso' => 'HR', 'dial' => '+385'],
            'Cuba' => ['iso' => 'CU', 'dial' => '+53'],
            'Cyprus' => ['iso' => 'CY', 'dial' => '+357'],
            'Czechia' => ['iso' => 'CZ', 'dial' => '+420'],
            'Denmark' => ['iso' => 'DK', 'dial' => '+45'],
            'Djibouti' => ['iso' => 'DJ', 'dial' => '+253'],
            'Dominica' => ['iso' => 'DM', 'dial' => '+1767'],
            'Dominican Republic' => ['iso' => 'DO', 'dial' => '+1809'],
            'Ecuador' => ['iso' => 'EC', 'dial' => '+593'],
            'Egypt' => ['iso' => 'EG', 'dial' => '+20'],
            'El Salvador' => ['iso' => 'SV', 'dial' => '+503'],
            'Equatorial Guinea' => ['iso' => 'GQ', 'dial' => '+240'],
            'Eritrea' => ['iso' => 'ER', 'dial' => '+291'],
            'Estonia' => ['iso' => 'EE', 'dial' => '+372'],
            'Eswatini' => ['iso' => 'SZ', 'dial' => '+268'],
            'Ethiopia' => ['iso' => 'ET', 'dial' => '+251'],
            'Fiji' => ['iso' => 'FJ', 'dial' => '+679'],
            'Finland' => ['iso' => 'FI', 'dial' => '+358'],
            'France' => ['iso' => 'FR', 'dial' => '+33'],
            'Gabon' => ['iso' => 'GA', 'dial' => '+241'],
            'Gambia' => ['iso' => 'GM', 'dial' => '+220'],
            'Georgia' => ['iso' => 'GE', 'dial' => '+995'],
            'Germany' => ['iso' => 'DE', 'dial' => '+49'],
            'Ghana' => ['iso' => 'GH', 'dial' => '+233'],
            'Greece' => ['iso' => 'GR', 'dial' => '+30'],
            'Grenada' => ['iso' => 'GD', 'dial' => '+1473'],
            'Guatemala' => ['iso' => 'GT', 'dial' => '+502'],
            'Guinea' => ['iso' => 'GN', 'dial' => '+224'],
            'Guinea-Bissau' => ['iso' => 'GW', 'dial' => '+245'],
            'Guyana' => ['iso' => 'GY', 'dial' => '+592'],
            'Haiti' => ['iso' => 'HT', 'dial' => '+509'],
            'Honduras' => ['iso' => 'HN', 'dial' => '+504'],
            'Hungary' => ['iso' => 'HU', 'dial' => '+36'],
            'Iceland' => ['iso' => 'IS', 'dial' => '+354'],
            'India' => ['iso' => 'IN', 'dial' => '+91'],
            'Indonesia' => ['iso' => 'ID', 'dial' => '+62'],
            'Iran' => ['iso' => 'IR', 'dial' => '+98'],
            'Iraq' => ['iso' => 'IQ', 'dial' => '+964'],
            'Ireland' => ['iso' => 'IE', 'dial' => '+353'],
            'Israel' => ['iso' => 'IL', 'dial' => '+972'],
            'Italy' => ['iso' => 'IT', 'dial' => '+39'],
            'Ivory Coast' => ['iso' => 'CI', 'dial' => '+225'],
            'Jamaica' => ['iso' => 'JM', 'dial' => '+1876'],
            'Japan' => ['iso' => 'JP', 'dial' => '+81'],
            'Jordan' => ['iso' => 'JO', 'dial' => '+962'],
            'Kazakhstan' => ['iso' => 'KZ', 'dial' => '+7'],
            'Kenya' => ['iso' => 'KE', 'dial' => '+254'],
            'Kiribati' => ['iso' => 'KI', 'dial' => '+686'],
            'Kosovo' => ['iso' => 'XK', 'dial' => '+383'],
            'Kuwait' => ['iso' => 'KW', 'dial' => '+965'],
            'Kyrgyzstan' => ['iso' => 'KG', 'dial' => '+996'],
            'Laos' => ['iso' => 'LA', 'dial' => '+856'],
            'Latvia' => ['iso' => 'LV', 'dial' => '+371'],
            'Lebanon' => ['iso' => 'LB', 'dial' => '+961'],
            'Lesotho' => ['iso' => 'LS', 'dial' => '+266'],
            'Liberia' => ['iso' => 'LR', 'dial' => '+231'],
            'Libya' => ['iso' => 'LY', 'dial' => '+218'],
            'Liechtenstein' => ['iso' => 'LI', 'dial' => '+423'],
            'Lithuania' => ['iso' => 'LT', 'dial' => '+370'],
            'Luxembourg' => ['iso' => 'LU', 'dial' => '+352'],
            'Madagascar' => ['iso' => 'MG', 'dial' => '+261'],
            'Malawi' => ['iso' => 'MW', 'dial' => '+265'],
            'Malaysia' => ['iso' => 'MY', 'dial' => '+60'],
            'Maldives' => ['iso' => 'MV', 'dial' => '+960'],
            'Mali' => ['iso' => 'ML', 'dial' => '+223'],
            'Malta' => ['iso' => 'MT', 'dial' => '+356'],
            'Marshall Islands' => ['iso' => 'MH', 'dial' => '+692'],
            'Mauritania' => ['iso' => 'MR', 'dial' => '+222'],
            'Mauritius' => ['iso' => 'MU', 'dial' => '+230'],
            'Mexico' => ['iso' => 'MX', 'dial' => '+52'],
            'Micronesia' => ['iso' => 'FM', 'dial' => '+691'],
            'Moldova' => ['iso' => 'MD', 'dial' => '+373'],
            'Monaco' => ['iso' => 'MC', 'dial' => '+377'],
            'Mongolia' => ['iso' => 'MN', 'dial' => '+976'],
            'Montenegro' => ['iso' => 'ME', 'dial' => '+382'],
            'Morocco' => ['iso' => 'MA', 'dial' => '+212'],
            'Mozambique' => ['iso' => 'MZ', 'dial' => '+258'],
            'Myanmar' => ['iso' => 'MM', 'dial' => '+95'],
            'Namibia' => ['iso' => 'NA', 'dial' => '+264'],
            'Nauru' => ['iso' => 'NR', 'dial' => '+674'],
            'Nepal' => ['iso' => 'NP', 'dial' => '+977'],
            'Netherlands' => ['iso' => 'NL', 'dial' => '+31'],
            'New Zealand' => ['iso' => 'NZ', 'dial' => '+64'],
            'Nicaragua' => ['iso' => 'NI', 'dial' => '+505'],
            'Niger' => ['iso' => 'NE', 'dial' => '+227'],
            'Nigeria' => ['iso' => 'NG', 'dial' => '+234'],
            'North Korea' => ['iso' => 'KP', 'dial' => '+850'],
            'North Macedonia' => ['iso' => 'MK', 'dial' => '+389'],
            'Norway' => ['iso' => 'NO', 'dial' => '+47'],
            'Oman' => ['iso' => 'OM', 'dial' => '+968'],
            'Pakistan' => ['iso' => 'PK', 'dial' => '+92'],
            'Palau' => ['iso' => 'PW', 'dial' => '+680'],
            'Palestine' => ['iso' => 'PS', 'dial' => '+970'],
            'Panama' => ['iso' => 'PA', 'dial' => '+507'],
            'Papua New Guinea' => ['iso' => 'PG', 'dial' => '+675'],
            'Paraguay' => ['iso' => 'PY', 'dial' => '+595'],
            'Peru' => ['iso' => 'PE', 'dial' => '+51'],
            'Philippines' => ['iso' => 'PH', 'dial' => '+63'],
            'Poland' => ['iso' => 'PL', 'dial' => '+48'],
            'Portugal' => ['iso' => 'PT', 'dial' => '+351'],
            'Qatar' => ['iso' => 'QA', 'dial' => '+974'],
            'Romania' => ['iso' => 'RO', 'dial' => '+40'],
            'Russia' => ['iso' => 'RU', 'dial' => '+7'],
            'Rwanda' => ['iso' => 'RW', 'dial' => '+250'],
            'Saint Kitts and Nevis' => ['iso' => 'KN', 'dial' => '+1869'],
            'Saint Lucia' => ['iso' => 'LC', 'dial' => '+1758'],
            'Saint Vincent and the Grenadines' => ['iso' => 'VC', 'dial' => '+1784'],
            'Samoa' => ['iso' => 'WS', 'dial' => '+685'],
            'San Marino' => ['iso' => 'SM', 'dial' => '+378'],
            'Sao Tome and Principe' => ['iso' => 'ST', 'dial' => '+239'],
            'Saudi Arabia' => ['iso' => 'SA', 'dial' => '+966'],
            'Senegal' => ['iso' => 'SN', 'dial' => '+221'],
            'Serbia' => ['iso' => 'RS', 'dial' => '+381'],
            'Seychelles' => ['iso' => 'SC', 'dial' => '+248'],
            'Sierra Leone' => ['iso' => 'SL', 'dial' => '+232'],
            'Singapore' => ['iso' => 'SG', 'dial' => '+65'],
            'Slovakia' => ['iso' => 'SK', 'dial' => '+421'],
            'Slovenia' => ['iso' => 'SI', 'dial' => '+386'],
            'Solomon Islands' => ['iso' => 'SB', 'dial' => '+677'],
            'Somalia' => ['iso' => 'SO', 'dial' => '+252'],
            'South Africa' => ['iso' => 'ZA', 'dial' => '+27'],
            'South Korea' => ['iso' => 'KR', 'dial' => '+82'],
            'South Sudan' => ['iso' => 'SS', 'dial' => '+211'],
            'Spain' => ['iso' => 'ES', 'dial' => '+34'],
            'Sri Lanka' => ['iso' => 'LK', 'dial' => '+94'],
            'Sudan' => ['iso' => 'SD', 'dial' => '+249'],
            'Suriname' => ['iso' => 'SR', 'dial' => '+597'],
            'Sweden' => ['iso' => 'SE', 'dial' => '+46'],
            'Switzerland' => ['iso' => 'CH', 'dial' => '+41'],
            'Syria' => ['iso' => 'SY', 'dial' => '+963'],
            'Taiwan' => ['iso' => 'TW', 'dial' => '+886'],
            'Tajikistan' => ['iso' => 'TJ', 'dial' => '+992'],
            'Tanzania' => ['iso' => 'TZ', 'dial' => '+255'],
            'Thailand' => ['iso' => 'TH', 'dial' => '+66'],
            'Timor-Leste' => ['iso' => 'TL', 'dial' => '+670'],
            'Togo' => ['iso' => 'TG', 'dial' => '+228'],
            'Tonga' => ['iso' => 'TO', 'dial' => '+676'],
            'Trinidad and Tobago' => ['iso' => 'TT', 'dial' => '+1868'],
            'Tunisia' => ['iso' => 'TN', 'dial' => '+216'],
            'Turkey' => ['iso' => 'TR', 'dial' => '+90'],
            'Turkmenistan' => ['iso' => 'TM', 'dial' => '+993'],
            'Tuvalu' => ['iso' => 'TV', 'dial' => '+688'],
            'Uganda' => ['iso' => 'UG', 'dial' => '+256'],
            'Ukraine' => ['iso' => 'UA', 'dial' => '+380'],
            'United Arab Emirates' => ['iso' => 'AE', 'dial' => '+971'],
            'United Kingdom' => ['iso' => 'GB', 'dial' => '+44'],
            'United States' => ['iso' => 'US', 'dial' => '+1'],
            'Uruguay' => ['iso' => 'UY', 'dial' => '+598'],
            'Uzbekistan' => ['iso' => 'UZ', 'dial' => '+998'],
            'Vanuatu' => ['iso' => 'VU', 'dial' => '+678'],
            'Vatican City' => ['iso' => 'VA', 'dial' => '+379'],
            'Venezuela' => ['iso' => 'VE', 'dial' => '+58'],
            'Vietnam' => ['iso' => 'VN', 'dial' => '+84'],
            'Yemen' => ['iso' => 'YE', 'dial' => '+967'],
            'Zambia' => ['iso' => 'ZM', 'dial' => '+260'],
            'Zimbabwe' => ['iso' => 'ZW', 'dial' => '+263'],
        ];
    }

}

if (!function_exists('getCountryStatesMap')) {

    /**
     * States/provinces for the ~35 countries where that's a short, stable,
     * enumerable list. Keyed by the same country name used as the
     * <option value> in getCountryOptions(), so both maps line up directly.
     *
     * @return array<string,string[]>
     */
    function getCountryStatesMap(): array {
        return [
            'United States' => ['Alabama','Alaska','Arizona','Arkansas','California','Colorado','Connecticut','Delaware','Florida','Georgia','Hawaii','Idaho','Illinois','Indiana','Iowa','Kansas','Kentucky','Louisiana','Maine','Maryland','Massachusetts','Michigan','Minnesota','Mississippi','Missouri','Montana','Nebraska','Nevada','New Hampshire','New Jersey','New Mexico','New York','North Carolina','North Dakota','Ohio','Oklahoma','Oregon','Pennsylvania','Rhode Island','South Carolina','South Dakota','Tennessee','Texas','Utah','Vermont','Virginia','Washington','West Virginia','Wisconsin','Wyoming','District of Columbia'],
            'Canada' => ['Alberta','British Columbia','Manitoba','New Brunswick','Newfoundland and Labrador','Northwest Territories','Nova Scotia','Nunavut','Ontario','Prince Edward Island','Quebec','Saskatchewan','Yukon'],
            'Nigeria' => ['Abia','Adamawa','Akwa Ibom','Anambra','Bauchi','Bayelsa','Benue','Borno','Cross River','Delta','Ebonyi','Edo','Ekiti','Enugu','Gombe','Imo','Jigawa','Kaduna','Kano','Katsina','Kebbi','Kogi','Kwara','Lagos','Nasarawa','Niger','Ogun','Ondo','Osun','Oyo','Plateau','Rivers','Sokoto','Taraba','Yobe','Zamfara','Federal Capital Territory'],
            'Ghana' => ['Ahafo','Ashanti','Bono','Bono East','Central','Eastern','Greater Accra','North East','Northern','Oti','Savannah','Upper East','Upper West','Volta','Western','Western North'],
            'India' => ['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Delhi'],
            'Australia' => ['Australian Capital Territory','New South Wales','Northern Territory','Queensland','South Australia','Tasmania','Victoria','Western Australia'],
            'United Kingdom' => ['England','Northern Ireland','Scotland','Wales'],
            'Germany' => ['Baden-Württemberg','Bavaria','Berlin','Brandenburg','Bremen','Hamburg','Hesse','Lower Saxony','Mecklenburg-Vorpommern','North Rhine-Westphalia','Rhineland-Palatinate','Saarland','Saxony','Saxony-Anhalt','Schleswig-Holstein','Thuringia'],
            'Mexico' => ['Aguascalientes','Baja California','Baja California Sur','Campeche','Chiapas','Chihuahua','Coahuila','Colima','Durango','Guanajuato','Guerrero','Hidalgo','Jalisco','Mexico City','México','Michoacán','Morelos','Nayarit','Nuevo León','Oaxaca','Puebla','Querétaro','Quintana Roo','San Luis Potosí','Sinaloa','Sonora','Tabasco','Tamaulipas','Tlaxcala','Veracruz','Yucatán','Zacatecas'],
            'Brazil' => ['Acre','Alagoas','Amapá','Amazonas','Bahia','Ceará','Distrito Federal','Espírito Santo','Goiás','Maranhão','Mato Grosso','Mato Grosso do Sul','Minas Gerais','Pará','Paraíba','Paraná','Pernambuco','Piauí','Rio de Janeiro','Rio Grande do Norte','Rio Grande do Sul','Rondônia','Roraima','Santa Catarina','São Paulo','Sergipe','Tocantins'],
            'South Africa' => ['Eastern Cape','Free State','Gauteng','KwaZulu-Natal','Limpopo','Mpumalanga','Northern Cape','North West','Western Cape'],
            'United Arab Emirates' => ['Abu Dhabi','Ajman','Dubai','Fujairah','Ras Al Khaimah','Sharjah','Umm Al Quwain'],
            'Kenya' => ['Baringo','Bomet','Bungoma','Busia','Elgeyo-Marakwet','Embu','Garissa','Homa Bay','Isiolo','Kajiado','Kakamega','Kericho','Kiambu','Kilifi','Kirinyaga','Kisii','Kisumu','Kitui','Kwale','Laikipia','Lamu','Machakos','Makueni','Mandera','Marsabit','Meru','Migori','Mombasa','Muranga','Nairobi','Nakuru','Nandi','Narok','Nyamira','Nyandarua','Nyeri','Samburu','Siaya','Taita-Taveta','Tana River','Tharaka-Nithi','Trans Nzoia','Turkana','Uasin Gishu','Vihiga','Wajir','West Pokot'],
            'Pakistan' => ['Balochistan','Khyber Pakhtunkhwa','Punjab','Sindh','Azad Kashmir','Gilgit-Baltistan','Islamabad Capital Territory'],
            'Egypt' => ['Alexandria','Aswan','Asyut','Beheira','Beni Suef','Cairo','Dakahlia','Damietta','Faiyum','Gharbia','Giza','Ismailia','Kafr El Sheikh','Luxor','Matrouh','Minya','Monufia','New Valley','North Sinai','Port Said','Qalyubia','Qena','Red Sea','Sharqia','Sohag','South Sinai','Suez'],
            'Indonesia' => ['Aceh','Bali','Banten','Bengkulu','Central Java','Central Kalimantan','Central Sulawesi','East Java','East Kalimantan','East Nusa Tenggara','Gorontalo','Jakarta','Jambi','Lampung','Maluku','North Kalimantan','North Maluku','North Sulawesi','North Sumatra','Papua','Riau','Riau Islands','South Kalimantan','South Sulawesi','South Sumatra','Southeast Sulawesi','West Java','West Kalimantan','West Nusa Tenggara','West Papua','West Sulawesi','West Sumatra','Yogyakarta'],
            'Philippines' => ['Ilocos Region','Cagayan Valley','Central Luzon','Calabarzon','Mimaropa','Bicol Region','Western Visayas','Central Visayas','Eastern Visayas','Zamboanga Peninsula','Northern Mindanao','Davao Region','Soccsksargen','Caraga','Bangsamoro','Cordillera Administrative Region','National Capital Region'],
            'Malaysia' => ['Johor','Kedah','Kelantan','Malacca','Negeri Sembilan','Pahang','Penang','Perak','Perlis','Sabah','Sarawak','Selangor','Terengganu','Kuala Lumpur','Labuan','Putrajaya'],
            'China' => ['Anhui','Beijing','Chongqing','Fujian','Gansu','Guangdong','Guangxi','Guizhou','Hainan','Hebei','Heilongjiang','Henan','Hubei','Hunan','Inner Mongolia','Jiangsu','Jiangxi','Jilin','Liaoning','Ningxia','Qinghai','Shaanxi','Shandong','Shanghai','Shanxi','Sichuan','Tianjin','Tibet','Xinjiang','Yunnan','Zhejiang'],
            'Argentina' => ['Buenos Aires','Catamarca','Chaco','Chubut','Córdoba','Corrientes','Entre Ríos','Formosa','Jujuy','La Pampa','La Rioja','Mendoza','Misiones','Neuquén','Río Negro','Salta','San Juan','San Luis','Santa Cruz','Santa Fe','Santiago del Estero','Tierra del Fuego','Tucumán','Ciudad Autónoma de Buenos Aires'],
            'Italy' => ['Abruzzo','Aosta Valley','Apulia','Basilicata','Calabria','Campania','Emilia-Romagna','Friuli-Venezia Giulia','Lazio','Liguria','Lombardy','Marche','Molise','Piedmont','Sardinia','Sicily','Trentino-Alto Adige','Tuscany','Umbria','Veneto'],
            'Spain' => ['Andalusia','Aragon','Asturias','Balearic Islands','Basque Country','Canary Islands','Cantabria','Castile and León','Castilla-La Mancha','Catalonia','Extremadura','Galicia','La Rioja','Madrid','Murcia','Navarre','Valencia'],
            'France' => ['Auvergne-Rhône-Alpes','Bourgogne-Franche-Comté','Brittany','Centre-Val de Loire','Corsica','Grand Est','Hauts-de-France','Île-de-France','Normandy','Nouvelle-Aquitaine','Occitanie','Pays de la Loire',"Provence-Alpes-Côte d'Azur"],
            'Turkey' => ['Adana','Ankara','Antalya','Bursa','Diyarbakır','Erzurum','Eskişehir','Gaziantep','Istanbul','İzmir','Kayseri','Konya','Mersin','Samsun','Şanlıurfa','Trabzon'],
            'Saudi Arabia' => ['Asir','Al Bahah','Eastern Province','Ha\'il','Jazan','Al Jawf','Madinah','Makkah','Najran','Northern Borders','Qassim','Riyadh','Tabuk'],
            'New Zealand' => ['Auckland','Bay of Plenty','Canterbury','Gisborne',"Hawke's Bay",'Manawatu-Whanganui','Marlborough','Nelson','Northland','Otago','Southland','Taranaki','Tasman','Waikato','Wellington','West Coast'],
            'Ethiopia' => ['Addis Ababa','Afar','Amhara','Benishangul-Gumuz','Dire Dawa','Gambela','Harari','Oromia','Sidama','Somali','South West Ethiopia Peoples','Southern Nations, Nationalities, and Peoples','Tigray'],
            'Tanzania' => ['Arusha','Dar es Salaam','Dodoma','Geita','Iringa','Kagera','Katavi','Kigoma','Kilimanjaro','Lindi','Manyara','Mara','Mbeya','Morogoro','Mtwara','Mwanza','Njombe','Pemba North','Pemba South','Pwani','Rukwa','Ruvuma','Shinyanga','Simiyu','Singida','Tabora','Tanga','Unguja North','Unguja South','Zanzibar Urban/West'],
            'Uganda' => ['Central','Eastern','Northern','Western'],
            'Zimbabwe' => ['Bulawayo','Harare','Manicaland','Mashonaland Central','Mashonaland East','Mashonaland West','Masvingo','Matabeleland North','Matabeleland South','Midlands'],
            'Colombia' => ['Amazonas','Antioquia','Arauca','Atlántico','Bogotá','Bolívar','Boyacá','Caldas','Caquetá','Casanare','Cauca','Cesar','Chocó','Córdoba','Cundinamarca','Guainía','Guaviare','Huila','La Guajira','Magdalena','Meta','Nariño','Norte de Santander','Putumayo','Quindío','Risaralda','San Andrés y Providencia','Santander','Sucre','Tolima','Valle del Cauca','Vaupés','Vichada'],
            'Peru' => ['Amazonas','Áncash','Apurímac','Arequipa','Ayacucho','Cajamarca','Callao','Cusco','Huancavelica','Huánuco','Ica','Junín','La Libertad','Lambayeque','Lima','Loreto','Madre de Dios','Moquegua','Pasco','Piura','Puno','San Martín','Tacna','Tumbes','Ucayali'],
            'Switzerland' => ['Aargau','Appenzell Ausserrhoden','Appenzell Innerrhoden','Basel-Landschaft','Basel-Stadt','Bern','Fribourg','Geneva','Glarus','Graubünden','Jura','Lucerne','Neuchâtel','Nidwalden','Obwalden','Schaffhausen','Schwyz','Solothurn','St. Gallen','Thurgau','Ticino','Uri','Valais','Vaud','Zug','Zürich'],
        ];
    }

}

if (!function_exists('getStatesForCountry')) {

    /** @return string[] */
    function getStatesForCountry(string $countryName): array {
        $map = getCountryStatesMap();
        return $map[$countryName] ?? [];
    }

}

if (!function_exists('getDialCodeForCountry')) {

    function getDialCodeForCountry(string $countryName): string {
        $options = getCountryOptions();
        return $options[$countryName]['dial'] ?? '';
    }

}

if (!function_exists('getIsoForCountry')) {

    function getIsoForCountry(string $countryName): string {
        $options = getCountryOptions();
        return $options[$countryName]['iso'] ?? '';
    }

}

if (!function_exists('getZipPlaceholder')) {

    /**
     * A representative example, not a format guarantee — shown as the
     * zip/postal input's placeholder so the field still reads as free text.
     */
    function getZipPlaceholder(string $countryName): string {
        $examples = [
            'United States' => '90210', 'Canada' => 'K1A 0B1', 'United Kingdom' => 'SW1A 1AA',
            'Ghana' => 'GA-039-5028', 'Nigeria' => '100001', 'India' => '110001',
            'Australia' => '2000', 'Germany' => '10115', 'France' => '75001',
            'Brazil' => '01310-100', 'South Africa' => '0001', 'Japan' => '100-0001',
            'China' => '100000', 'Mexico' => '01000', 'Kenya' => '00100',
            'Netherlands' => '1011 AB', 'Spain' => '28001', 'Italy' => '00100',
            'Ireland' => 'D01 F5P2', 'Singapore' => '018956', 'United Arab Emirates' => '00000',
        ];
        return $examples[$countryName] ?? 'Postal / ZIP code';
    }

}

if (!function_exists('getPhoneFormatMap')) {

    /**
     * Digit-grouping pattern per country for the local (post-dial-code)
     * part of a phone number — e.g. Ghana => [2,3,4] renders "24 123
     * 4567". Every pattern sums to 10 or fewer digits: the app enforces
     * a hard 10-digit cap on phone input everywhere, so groupings are
     * illustrative spacing for readability, not a claim of telecom
     * accuracy for every country's real numbering plan. '__default__'
     * is used for any country not explicitly listed here.
     */
    function getPhoneFormatMap(): array {
        return [
            '__default__'          => [3, 3, 4],
            'United States'        => [3, 3, 4],
            'Canada'                => [3, 3, 4],
            'Nigeria'               => [3, 3, 4],
            'Ghana'                 => [2, 3, 4],
            'India'                 => [5, 5],
            'Australia'             => [3, 3, 3],
            'United Kingdom'        => [4, 3, 3],
            'Germany'               => [3, 3, 4],
            'Mexico'                => [2, 4, 4],
            'Brazil'                => [2, 4, 4],
            'South Africa'          => [2, 3, 4],
            'United Arab Emirates'  => [2, 3, 4],
            'Kenya'                 => [3, 3, 3],
            'Pakistan'              => [3, 3, 4],
            'Egypt'                 => [3, 3, 4],
            'Indonesia'             => [3, 4, 3],
            'Philippines'           => [3, 3, 4],
            'Malaysia'              => [2, 3, 4],
            'China'                 => [3, 3, 4],
            'Argentina'             => [2, 4, 4],
            'Italy'                 => [3, 3, 4],
            'Spain'                 => [3, 3, 3],
            'France'                => [3, 3, 3],
            'Turkey'                => [3, 3, 4],
            'Saudi Arabia'          => [2, 3, 4],
            'New Zealand'           => [2, 3, 4],
            'Ethiopia'              => [2, 3, 4],
            'Tanzania'              => [3, 3, 3],
            'Uganda'                => [3, 3, 3],
            'Zimbabwe'              => [2, 3, 4],
            'Colombia'              => [3, 3, 4],
            'Peru'                  => [3, 3, 3],
            'Switzerland'           => [2, 3, 4],
        ];
    }

}

if (!function_exists('getGeoJsForOptions')) {

    /**
     * JSON payload for the shared assets/js/geo-fields.js enhancer:
     * dial code + state list per country, keyed the same as the <option
     * value> so the JS can look either up directly from the selected text.
     *
     * @return array{dial: array<string,string>, states: array<string,string[]>, phoneFormats: array<string,int[]>}
     */
    function getGeoJsForOptions(): array {
        $dial = [];
        foreach (getCountryOptions() as $name => $info) {
            $dial[$name] = $info['dial'];
        }
        return ['dial' => $dial, 'states' => getCountryStatesMap(), 'phoneFormats' => getPhoneFormatMap()];
    }

}

if (!function_exists('renderCountrySelectOptions')) {

    /**
     * <option> markup for every country, alphabetically, with the given
     * value pre-selected. Shared by every country <select> in the app.
     */
    function renderCountrySelectOptions(string $selected = ''): string {
        $names = array_keys(getCountryOptions());
        sort($names);
        $html = '';
        foreach ($names as $name) {
            $sel = ($name === $selected) ? ' selected' : '';
            $html .= '<option value="' . e($name) . '"' . $sel . '>' . e($name) . '</option>';
        }
        return $html;
    }

}

if (!function_exists('renderGeoDataScript')) {

    /**
     * <script> block defining window.GEO_DATA / window.GEO_ZIP_PLACEHOLDERS
     * for assets/js/geo-fields.js. Include once per page, before that script tag.
     */
    function renderGeoDataScript(): string {
        $zipMap = [];
        foreach (array_keys(getCountryOptions()) as $name) {
            $zipMap[$name] = getZipPlaceholder($name);
        }
        return '<script>'
             . 'window.GEO_DATA=' . json_encode(getGeoJsForOptions()) . ';'
             . 'window.GEO_ZIP_PLACEHOLDERS=' . json_encode($zipMap) . ';'
             . '</script>';
    }

}
