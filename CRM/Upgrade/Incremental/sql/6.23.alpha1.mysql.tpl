{* file to handle db changes in 6.23.alpha1 during upgrade *}

-- dev/core#7050
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'ES' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'A Coruña' WHERE country_id = @country_id AND name = 'La Coruña';

-- Afghanistan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'AF' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Nangarhar' WHERE country_id = @country_id AND name = 'Nangrahar';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'DAY', 'Daykundi'),
(@country_id, 'PAN', 'Panjshayr');

-- Algeria
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'DZ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Aïn Témouchent' WHERE country_id = @country_id AND name = 'Ain Tmouchent';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '49', 'Timimoun'),
(@country_id, '50', 'Bordj Badji Mokhtar'),
(@country_id, '51', 'Ouled Djellal'),
(@country_id, '52', 'Béni Abbès'),
(@country_id, '53', 'In Salah'),
(@country_id, '54', 'In Guezzam'),
(@country_id, '55', 'Touggourt'),
(@country_id, '56', 'Djanet'),
(@country_id, '57', 'El Meghaier'),
(@country_id, '58', 'El Meniaa');

-- Azerbaijan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'AZ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Beylaqan' WHERE country_id = @country_id AND name = 'Beylagan';
UPDATE IGNORE civicrm_state_province SET name = 'Cabrayil' WHERE country_id = @country_id AND name = 'Cabrayll';

-- Belarus
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'BY' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'HM', 'Horad Minsk');

-- Bhutan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'BT' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Samdrup Jongkhar' WHERE country_id = @country_id AND name = 'Samdrup Jongkha';
UPDATE IGNORE civicrm_state_province SET name = 'Samtse' WHERE country_id = @country_id AND name = 'Samtee';

-- Bolivia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'BO' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'S', 'Santa Cruz');

-- Bosnia and Herzegovina
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'BA' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Federacija Bosne i Hercegovine' WHERE country_id = @country_id AND name = 'Federacija Bosna i Hercegovina';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'BRC', 'Brčko distrikt');

-- Botswana
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'BW' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'CH', 'Chobe'),
(@country_id, 'FR', 'Francistown'),
(@country_id, 'GA', 'Gaborone'),
(@country_id, 'JW', 'Jwaneng'),
(@country_id, 'LO', 'Lobatse'),
(@country_id, 'SP', 'Selibe Phikwe'),
(@country_id, 'ST', 'Sowa Town');

-- Burkina Faso
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'BF' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Koulpélogo' WHERE country_id = @country_id AND name = 'Koulpulogo';
UPDATE IGNORE civicrm_state_province SET name = 'Sissili' WHERE country_id = @country_id AND name = 'Siasili';
UPDATE IGNORE civicrm_state_province SET name = 'Tuy' WHERE country_id = @country_id AND name = 'Tui';

-- Cambodia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'KH' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Krong Preah Sihanouk' WHERE country_id = @country_id AND name = 'Xrong Preah Sihanouk';
UPDATE IGNORE civicrm_state_province SET name = 'Kampong Chaam' WHERE country_id = @country_id AND name = 'Rampong Chaam';
UPDATE IGNORE civicrm_state_province SET name = 'Kaoh Kong' WHERE country_id = @country_id AND name = 'Kach Kong';
UPDATE IGNORE civicrm_state_province SET name = 'Kracheh' WHERE country_id = @country_id AND name = 'Krachoh';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '25', 'Tbong Khmum');

-- Cameroon
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CM' LIMIT 1);
UPDATE civicrm_state_province SET abbreviation = 'SU' WHERE country_id = @country_id AND name = 'South' AND abbreviation = 'SW';

-- Cape Verde
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CV' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'CA', 'Santa Catarina'),
(@country_id, 'CF', 'Santa Catarina do Fogo'),
(@country_id, 'CR', 'Santa Cruz'),
(@country_id, 'RS', 'Ribeira Grande de Santiago'),
(@country_id, 'SO', 'São Lourenço dos Órgãos'),
(@country_id, 'SS', 'São Salvador do Mundo');

-- Chile
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CL' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'NB', 'Ñuble');

-- China
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CN' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Nei Mongol' WHERE country_id = @country_id AND name = 'Neia Mongol (mn)';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '64', 'Ningxia');

-- Colombia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CO' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Amazonas' WHERE country_id = @country_id AND name = 'Amazonea';
UPDATE IGNORE civicrm_state_province SET name = 'Caldas' WHERE country_id = @country_id AND name = 'Caldea';

-- Congo, Republic of the
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CG' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '16', 'Pointe-Noire');

-- Croatia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'HR' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Bjelovarsko-bilogorska županija' WHERE country_id = @country_id AND name = 'Bjelovarsko-bilogorska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Brodsko-posavska županija' WHERE country_id = @country_id AND name = 'Brodsko-posavska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Dubrovačko-neretvanska županija' WHERE country_id = @country_id AND name = 'Dubrovacko-neretvanska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Istarska županija' WHERE country_id = @country_id AND name = 'Istarska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Karlovačka županija' WHERE country_id = @country_id AND name = 'Karlovacka zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Koprivničko-križevačka županija' WHERE country_id = @country_id AND name = 'Koprivnickco-krizevacka zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Krapinsko-zagorska županija' WHERE country_id = @country_id AND name = 'Krapinako-zagorska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Ličko-senjska županija' WHERE country_id = @country_id AND name = 'Licko-senjska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Međimurska županija' WHERE country_id = @country_id AND name = 'Medimurska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Osječko-baranjska županija' WHERE country_id = @country_id AND name = 'Osjecko-baranjska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Požeško-slavonska županija' WHERE country_id = @country_id AND name = 'Pozesko-slavonska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Primorsko-goranska županija' WHERE country_id = @country_id AND name = 'Primorsko-goranska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Sisačko-moslavačka županija' WHERE country_id = @country_id AND name = 'Sisacko-moelavacka Iupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Splitsko-dalmatinska županija' WHERE country_id = @country_id AND name = 'Splitako-dalmatinska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Šibensko-kninska županija' WHERE country_id = @country_id AND name = 'Sibenako-kninska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Varaždinska županija' WHERE country_id = @country_id AND name = 'Varaidinska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Virovitičko-podravska županija' WHERE country_id = @country_id AND name = 'VirovitiEko-podravska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Vukovarsko-srijemska županija' WHERE country_id = @country_id AND name = 'VuRovarako-srijemska zupanija';
UPDATE IGNORE civicrm_state_province SET name = 'Zadarska županija' WHERE country_id = @country_id AND name = 'Zadaraka';
UPDATE IGNORE civicrm_state_province SET name = 'Zagrebačka županija' WHERE country_id = @country_id AND name = 'Zagrebacka zupanija';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '21', 'Grad Zagreb');

-- Cuba
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'CU' LIMIT 1);
UPDATE civicrm_address ref
INNER JOIN civicrm_state_province dup ON ref.state_province_id = dup.id
INNER JOIN civicrm_state_province orig ON orig.country_id = dup.country_id
  AND orig.abbreviation = CASE dup.name WHEN 'Pinar del Roo' THEN '01' WHEN 'Ciego de Avila' THEN '08' WHEN 'Camagoey' THEN '09' WHEN 'Holgun' THEN '11' WHEN 'Sancti Spritus' THEN '07' WHEN 'Municipio Especial Isla de la Juventud' THEN '99' END
SET ref.state_province_id = orig.id
WHERE dup.country_id = @country_id AND dup.abbreviation IN ('PR', 'CA', 'CG', 'HO', 'SS', 'IJ');
UPDATE civicrm_county ref
INNER JOIN civicrm_state_province dup ON ref.state_province_id = dup.id
INNER JOIN civicrm_state_province orig ON orig.country_id = dup.country_id
  AND orig.abbreviation = CASE dup.name WHEN 'Pinar del Roo' THEN '01' WHEN 'Ciego de Avila' THEN '08' WHEN 'Camagoey' THEN '09' WHEN 'Holgun' THEN '11' WHEN 'Sancti Spritus' THEN '07' WHEN 'Municipio Especial Isla de la Juventud' THEN '99' END
SET ref.state_province_id = orig.id
WHERE dup.country_id = @country_id AND dup.abbreviation IN ('PR', 'CA', 'CG', 'HO', 'SS', 'IJ');
DELETE dup FROM civicrm_state_province dup
INNER JOIN civicrm_state_province orig ON orig.country_id = dup.country_id
  AND orig.abbreviation = CASE dup.name WHEN 'Pinar del Roo' THEN '01' WHEN 'Ciego de Avila' THEN '08' WHEN 'Camagoey' THEN '09' WHEN 'Holgun' THEN '11' WHEN 'Sancti Spritus' THEN '07' WHEN 'Municipio Especial Isla de la Juventud' THEN '99' END
WHERE dup.country_id = @country_id AND dup.abbreviation IN ('PR', 'CA', 'CG', 'HO', 'SS', 'IJ');
UPDATE IGNORE civicrm_state_province SET name = 'Camagüey' WHERE country_id = @country_id AND name = 'Camagey';
UPDATE IGNORE civicrm_state_province SET name = 'Ciego de Ávila' WHERE country_id = @country_id AND name = 'Ciego de `vila';
UPDATE IGNORE civicrm_state_province SET name = 'Holguín' WHERE country_id = @country_id AND name = 'Holquin';

-- Djibouti
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'DJ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Ali Sabieh' WHERE country_id = @country_id AND name = 'Ali Sabiah';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'AR', 'Arta');

-- Dominican Republic
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'DO' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'María Trinidad Sánchez' WHERE country_id = @country_id AND name = 'Maroia Trinidad Sánchez';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '22', 'San Juan'),
(@country_id, '31', 'San José de Ocoa'),
(@country_id, '32', 'Santo Domingo');

-- Ecuador
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'EC' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'SD', 'Santo Domingo de los Tsáchilas'),
(@country_id, 'SE', 'Santa Elena');

-- Egypt
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'EG' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Ad Daqahliyah' WHERE country_id = @country_id AND name = 'Ad Daqahllyah';
UPDATE IGNORE civicrm_state_province SET name = 'Al Fayyum' WHERE country_id = @country_id AND name = 'Al Fayym';
UPDATE IGNORE civicrm_state_province SET name = 'Al Iskandariyah' WHERE country_id = @country_id AND name = 'Al Iskandarlyah';
UPDATE IGNORE civicrm_state_province SET name = "Al Isma'iliyah" WHERE country_id = @country_id AND name = 'Al Isma illyah';
UPDATE IGNORE civicrm_state_province SET name = 'Al Minufiyah' WHERE country_id = @country_id AND name = 'Al Minuflyah';
UPDATE IGNORE civicrm_state_province SET name = 'Al Qalyubiyah' WHERE country_id = @country_id AND name = 'Al Qalyublyah';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'LX', 'Al Uqsur');

-- Equatorial Guinea
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'GQ' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'DJ', 'Djibloho');

-- Ethiopia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'ET' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'SI', 'Sidama'),
(@country_id, 'SW', 'Southwest Ethiopia Peoples');

-- Gambia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'GM' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'W', 'Western');

-- Guinea-Bissau
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'GW' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Quinara' WHERE country_id = @country_id AND name = 'Quloara';
UPDATE IGNORE civicrm_state_province SET name = 'Tombali' WHERE country_id = @country_id AND name = 'Tombali S';

-- Hungary
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'HU' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'ER', 'Érd'),
(@country_id, 'VM', 'Veszprém (City)');

-- Iceland
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'IS' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Höfuðborgarsvæði utan Reykjavíkur' WHERE country_id = @country_id AND name = 'Hofuoborgarsvaeoi utan Reykjavikur';
UPDATE IGNORE civicrm_state_province SET name = 'Norðurland eystra' WHERE country_id = @country_id AND name = 'Norourland eystra';
UPDATE IGNORE civicrm_state_province SET name = 'Norðurland vestra' WHERE country_id = @country_id AND name = 'Norourland vestra';
UPDATE IGNORE civicrm_state_province SET name = 'Suðurland' WHERE country_id = @country_id AND name = 'Suourland';
UPDATE IGNORE civicrm_state_province SET name = 'Suðurnes' WHERE country_id = @country_id AND name = 'Suournes';
UPDATE IGNORE civicrm_state_province SET name = 'Vestfirðir' WHERE country_id = @country_id AND name = 'Vestfirolr';

-- Indonesia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'ID' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'PD', 'Papua Barat Daya'),
(@country_id, 'PE', 'Papua Pengunungan'),
(@country_id, 'PS', 'Papua Selatan'),
(@country_id, 'PT', 'Papua Tengah');

-- Iran, Islamic Republic of
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'IR' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Ilam' WHERE country_id = @country_id AND name = 'Iiam';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '30', 'Alborz');

-- Iraq
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'IQ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Al Basrah' WHERE country_id = @country_id AND name = 'Al Ba,rah';
UPDATE IGNORE civicrm_state_province SET name = 'An Najaf' WHERE country_id = @country_id AND name = 'An Najef';

-- Ireland
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'IE' LIMIT 1);
UPDATE civicrm_state_province SET abbreviation = 'CO' WHERE country_id = @country_id AND name = 'Cork' AND abbreviation = 'C';

-- Japan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'JP' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Fukushima' WHERE country_id = @country_id AND name = 'Fukusima';

-- Jordan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'JO' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = "'Ajlun" WHERE country_id = @country_id AND name = 'Ajln';
UPDATE IGNORE civicrm_state_province SET name = "Az Zarqa'" WHERE country_id = @country_id AND name = 'Az Zarga';
UPDATE civicrm_state_province SET abbreviation = 'IR' WHERE country_id = @country_id AND name = 'Irbid' AND abbreviation = 'JR';

-- Kazakhstan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'KZ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Atyrau oblysy' WHERE country_id = @country_id AND name = 'Atyrau oblyfiy';
UPDATE IGNORE civicrm_state_province SET name = 'Batys Qazaqstan oblysy' WHERE country_id = @country_id AND name = 'Batys Quzaqstan oblysy';
UPDATE IGNORE civicrm_state_province SET name = 'Ongtustik Qazaqstan oblysy' WHERE country_id = @country_id AND name = 'Ongtustik Quzaqstan oblysy';
UPDATE IGNORE civicrm_state_province SET name = 'Shyghys Qazaqstan oblysy' WHERE country_id = @country_id AND name = 'Shyghys Quzaqstan oblysy';
UPDATE IGNORE civicrm_state_province SET name = 'Soltustik Qazaqstan oblysy' WHERE country_id = @country_id AND name = 'Soltustik Quzaqstan oblysy';
UPDATE IGNORE civicrm_state_province SET name = 'Zhambyl oblysy' WHERE country_id = @country_id AND name = "Zhambyl oblysy Zhambylskaya oblast'";

-- Kuwait
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'KW' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Al Farwaniyah' WHERE country_id = @country_id AND name = 'Al Farwanlyah';
UPDATE IGNORE civicrm_state_province SET name = "Al Jahra'" WHERE country_id = @country_id AND name = 'Al Jahrah';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'MU', 'Mubarak al Kabir');

-- Kyrgyzstan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'KG' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'GO', 'Osh Shaary');

-- Lao People's Democratic Republic
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'LA' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Xaisomboun' WHERE country_id = @country_id AND name = 'Xiasomboun';
UPDATE IGNORE civicrm_state_province SET name = 'Xiangkhouang' WHERE country_id = @country_id AND name = 'Xiangkhoang';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'VI', 'Viangchan');

-- Lebanon
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'LB' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'AK', 'Akkar'),
(@country_id, 'BH', 'Baalbek-Hermel');

-- Liberia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'LR' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Grand Bassa' WHERE country_id = @country_id AND name = 'Grand Basaa';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'GP', 'Gbarpolu'),
(@country_id, 'RG', 'River Gee');

-- Malawi
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MW' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Phalombe' WHERE country_id = @country_id AND name = 'Phalomba';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'NE', 'Neno');

-- Mali
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'ML' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Koulikoro' WHERE country_id = @country_id AND name = 'Xoulikoro';
UPDATE IGNORE civicrm_state_province SET name = 'Ségou' WHERE country_id = @country_id AND name = 'S69ou';
UPDATE civicrm_state_province SET abbreviation = 'BKO' WHERE country_id = @country_id AND name = 'Bamako' AND abbreviation = 'BK0';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '9', 'Ménaka'),
(@country_id, '10', 'Taoudénit');

-- Marshall Islands
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MH' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Ailinglaplap' WHERE country_id = @country_id AND name = 'Ailinglapalap';
UPDATE civicrm_state_province SET abbreviation = 'WTH' WHERE country_id = @country_id AND name = 'Wotho' AND abbreviation = 'WTN';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'JAB', 'Jabat');

-- Mauritania
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MR' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Hodh el Gharbi' WHERE country_id = @country_id AND name = 'Hodh el Charbi';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '07', 'Adrar');

-- Mexico
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MX' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Michoacán' WHERE country_id = @country_id AND name = 'Michoacin';

-- Mongolia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MN' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Dornogovi' WHERE country_id = @country_id AND name = 'Dornogov,';
UPDATE IGNORE civicrm_state_province SET name = 'Dundgovi' WHERE country_id = @country_id AND name = 'DundgovL';
UPDATE IGNORE civicrm_state_province SET name = 'Govi-Sumber' WHERE country_id = @country_id AND name = 'Govi-Smber';
UPDATE IGNORE civicrm_state_province SET name = 'Suhbaatar' WHERE country_id = @country_id AND name = 'Shbaatar';

-- Morocco
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MA' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Benslimane' WHERE country_id = @country_id AND name = 'Ben Sllmane';
UPDATE IGNORE civicrm_state_province SET name = 'Casablanca [Dar el Beïda]' WHERE country_id = @country_id AND name = 'Casablanca  [Dar el Beïda]';
UPDATE IGNORE civicrm_state_province SET name = 'Chefchaouen' WHERE country_id = @country_id AND name = 'Chefchaouene';
UPDATE IGNORE civicrm_state_province SET name = 'Khémisset' WHERE country_id = @country_id AND name = 'Khemisaet';
UPDATE IGNORE civicrm_state_province SET name = 'Meknès' WHERE country_id = @country_id AND name = 'Meknsès';
UPDATE IGNORE civicrm_state_province SET name = 'Sidi Kacem' WHERE country_id = @country_id AND name = 'Sidl Kacem';
UPDATE civicrm_state_province SET abbreviation = 'LAR' WHERE country_id = @country_id AND name = 'Larache' AND abbreviation = 'LAP';

-- Mozambique
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MZ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Nampula' WHERE country_id = @country_id AND name = 'Numpula';
UPDATE IGNORE civicrm_state_province SET name = 'Niassa' WHERE country_id = @country_id AND name = 'Niaaea';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'L', 'Maputo (Province)');

-- Myanmar
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'MM' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '18', 'Nay Pyi Taw');

-- Nicaragua
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'NI' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'GR', 'Granada');

-- Niger
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'NE' LIMIT 1);
UPDATE civicrm_state_province SET abbreviation = '5' WHERE country_id = @country_id AND name = 'Tahoua' AND abbreviation = 'S';

-- Nigeria
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'NG' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Nasarawa' WHERE country_id = @country_id AND name = 'Nassarawa';

-- Norway
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'NO' LIMIT 1);
UPDATE civicrm_state_province SET abbreviation = '08' WHERE country_id = @country_id AND name = 'Telemark' AND abbreviation = '06';

-- Oman
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'OM' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Ad Dakhiliyah' WHERE country_id = @country_id AND name = 'Ad Dakhillyah';
UPDATE IGNORE civicrm_state_province SET name = 'Al Janubiyah' WHERE country_id = @country_id AND name = 'Al Janblyah';
UPDATE IGNORE civicrm_state_province SET name = 'Ash Sharqiyah' WHERE country_id = @country_id AND name = 'Ash Sharqlyah';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'BU', 'Al Buraymi');

-- Pakistan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'PK' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Khyber Pakhtunkhwa' WHERE country_id = @country_id AND name = 'Khyber Pakhtun Khawa';

-- Panama
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'PA' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Los Santos' WHERE country_id = @country_id AND name = 'Loa Santoa';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '3', 'Colón'),
(@country_id, '10', 'Panamá Oeste'),
(@country_id, 'EM', 'Emberá'),
(@country_id, 'NB', 'Ngäbe-Buglé'),
(@country_id, 'NT', 'Naso Tjër Di');

-- Papua New Guinea
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'PG' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Sandaun' WHERE country_id = @country_id AND name = 'Santaun';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'CPM', 'Central'),
(@country_id, 'HLA', 'Hela'),
(@country_id, 'JWK', 'Jiwaka'),
(@country_id, 'NPP', 'Northern'),
(@country_id, 'WPD', 'Western');

-- Paraguay
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'PY' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Caaguazú' WHERE country_id = @country_id AND name = 'Caeguazu';
UPDATE IGNORE civicrm_state_province SET name = 'Caazapá' WHERE country_id = @country_id AND name = 'Caazapl';
UPDATE IGNORE civicrm_state_province SET name = 'Misiones' WHERE country_id = @country_id AND name = 'Miaiones';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '11', 'Central');

-- Philippines
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'PH' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Negros Occidental' WHERE country_id = @country_id AND name = 'Negroe Occidental';
UPDATE IGNORE civicrm_state_province SET name = 'Zamboanga Sibugay' WHERE country_id = @country_id AND name = 'Zamboanga Sibiguey';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'DVO', 'Davao Occidental');

-- Russian Federation
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'RU' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Kabardino-Balkarskaya Respublika' WHERE country_id = @country_id AND name = 'Kabardino-Balkarskaya';
UPDATE IGNORE civicrm_state_province SET name = 'Kamchatskiy kray' WHERE country_id = @country_id AND name = "Kamchatka Krai'";
UPDATE IGNORE civicrm_state_province SET name = 'Permskiy kray' WHERE country_id = @country_id AND name = "Perm krai'";
UPDATE IGNORE civicrm_state_province SET name = "Zabaykal'skiy kray" WHERE country_id = @country_id AND name = "Zabaykalsky Krai'";

-- Samoa
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'WS' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = "Fa'asaleleaga" WHERE country_id = @country_id AND name = "Fa'aaaleleaga";

-- Saudi Arabia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SA' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Jizan' WHERE country_id = @country_id AND name = 'Jlzan';

-- Senegal
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SN' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'KA', 'Kaffrine'),
(@country_id, 'KE', 'Kédougou'),
(@country_id, 'SE', 'Sédhiou');

-- Sierra Leone
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SL' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'NW', 'North Western');

-- Slovakia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SK' LIMIT 1);
UPDATE civicrm_state_province SET abbreviation = 'NI' WHERE country_id = @country_id AND name = 'Nitriansky kraj' AND abbreviation = 'NJ';

-- Solomon Islands
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SB' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'CE', 'Central'),
(@country_id, 'CH', 'Choiseul'),
(@country_id, 'RB', 'Rennell and Bellona'),
(@country_id, 'WE', 'Western');

-- Somalia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SO' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Hiiraan' WHERE country_id = @country_id AND name = 'Hiirsan';
UPDATE IGNORE civicrm_state_province SET name = 'Sanaag' WHERE country_id = @country_id AND name = 'Saneag';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'BR', 'Bari');

-- Sri Lanka
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'LK' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Puttalam' WHERE country_id = @country_id AND name = 'Puttalum';
UPDATE IGNORE civicrm_state_province SET name = 'Vavuniya' WHERE country_id = @country_id AND name = 'VavunLya';

-- Sudan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SD' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Al Bahr al Ahmar' WHERE country_id = @country_id AND name = 'Al Bah al Ahmar';
UPDATE IGNORE civicrm_state_province SET name = 'An Nil al Abyad' WHERE country_id = @country_id AND name = 'An Nil al Abyaq';
UPDATE IGNORE civicrm_state_province SET name = 'Ash Shamaliyah' WHERE country_id = @country_id AND name = 'Ash Shamallyah';
UPDATE IGNORE civicrm_state_province SET name = 'Gharb Bahr al Ghazal' WHERE country_id = @country_id AND name = 'Gharb Ba~r al Ghazal';
UPDATE IGNORE civicrm_state_province SET name = 'Janub Kurdufan' WHERE country_id = @country_id AND name = 'Janub Rurdufan';
UPDATE IGNORE civicrm_state_province SET name = 'Junqali' WHERE country_id = @country_id AND name = 'Jnqall';
UPDATE IGNORE civicrm_state_province SET name = 'Shamal Bahr al Ghazal' WHERE country_id = @country_id AND name = 'Shamal Batr al Ghazal';

-- Suriname
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SR' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'PR', 'Para');

-- Sweden
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SE' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Jönköpings län' WHERE country_id = @country_id AND name = 'Jönkopings län';

-- Syrian Arab Republic
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'SY' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Hims' WHERE country_id = @country_id AND name = "Jim'";
UPDATE IGNORE civicrm_state_province SET name = 'Tartus' WHERE country_id = @country_id AND name = 'Tarts';

-- Taiwan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TW' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'KIN', 'Kinmen County'),
(@country_id, 'LIE', 'Lienchiang County');

-- Tanzania, United Republic of
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TZ' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Kigoma' WHERE country_id = @country_id AND name = 'Xigoma';
UPDATE IGNORE civicrm_state_province SET name = 'Kusini Pemba' WHERE country_id = @country_id AND name = 'Rusini Pemba';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '18', 'Mwanza'),
(@country_id, '27', 'Geita'),
(@country_id, '28', 'Katavi'),
(@country_id, '29', 'Njombe'),
(@country_id, '30', 'Simiyu'),
(@country_id, '31', 'Songwe');

-- Thailand
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TH' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Kamphaeng Phet' WHERE country_id = @country_id AND name = 'Kamphasng Phet';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '38', 'Bueng Kan');

-- Timor-Leste
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TL' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Baucau' WHERE country_id = @country_id AND name = 'Bacucau';
UPDATE IGNORE civicrm_state_province SET name = 'Lautém' WHERE country_id = @country_id AND name = 'Laulem';
UPDATE IGNORE civicrm_state_province SET name = 'Manufahi' WHERE country_id = @country_id AND name = 'Manafahi';

-- Togo
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TG' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Savanes' WHERE country_id = @country_id AND name = 'Savannes';
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'C', 'Centrale'),
(@country_id, 'P', 'Plateaux');

-- Tunisia
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TN' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Kasserine' WHERE country_id = @country_id AND name = 'Rasserine';
UPDATE IGNORE civicrm_state_province SET name = 'Le Kef' WHERE country_id = @country_id AND name = 'Le Ref';
UPDATE IGNORE civicrm_state_province SET name = 'Monastir' WHERE country_id = @country_id AND name = 'Moneatir';
UPDATE IGNORE civicrm_state_province SET name = 'Nabeul' WHERE country_id = @country_id AND name = 'Naboul';
UPDATE IGNORE civicrm_state_province SET name = 'Sidi Bouzid' WHERE country_id = @country_id AND name = 'Sidi Bouxid';

-- Turkey
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TR' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Adıyaman' WHERE country_id = @country_id AND name = 'Ad yaman';
UPDATE IGNORE civicrm_state_province SET name = 'Ağrı' WHERE country_id = @country_id AND name = 'Ag r';
UPDATE IGNORE civicrm_state_province SET name = 'Balıkesir' WHERE country_id = @country_id AND name = 'Bal kesir';
UPDATE IGNORE civicrm_state_province SET name = 'Çankırı' WHERE country_id = @country_id AND name = 'Cankir';
UPDATE IGNORE civicrm_state_province SET name = 'Eskişehir' WHERE country_id = @country_id AND name = "Eskis'ehir";
UPDATE IGNORE civicrm_state_province SET name = 'Gümüşhane' WHERE country_id = @country_id AND name = "Gms'hane";
UPDATE IGNORE civicrm_state_province SET name = 'Iğdır' WHERE country_id = @country_id AND name = 'Igidir';
UPDATE IGNORE civicrm_state_province SET name = 'Karabük' WHERE country_id = @country_id AND name = 'Karabk';
UPDATE IGNORE civicrm_state_province SET name = 'Kırşehir' WHERE country_id = @country_id AND name = "Kirs'ehir";
UPDATE IGNORE civicrm_state_province SET name = 'Kütahya' WHERE country_id = @country_id AND name = 'Ktahya';
UPDATE IGNORE civicrm_state_province SET name = 'Muğla' WHERE country_id = @country_id AND name = 'Mugila';
UPDATE IGNORE civicrm_state_province SET name = 'Nevşehir' WHERE country_id = @country_id AND name = "Nevs'ehir";
UPDATE IGNORE civicrm_state_province SET name = 'Niğde' WHERE country_id = @country_id AND name = 'Nigide';
UPDATE IGNORE civicrm_state_province SET name = 'Şanlıurfa' WHERE country_id = @country_id AND name = "S'anliurfa";
UPDATE IGNORE civicrm_state_province SET name = 'Şırnak' WHERE country_id = @country_id AND name = "S'rnak";
UPDATE IGNORE civicrm_state_province SET name = 'Uşak' WHERE country_id = @country_id AND name = "Us'ak";

-- Turkmenistan
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'TM' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'S', 'Aşgabat');

-- Ukraine
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'UA' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = "Odes'ka Oblast'" WHERE country_id = @country_id AND name = "Odes 'ka Oblast'";
UPDATE IGNORE civicrm_state_province SET name = "Sums'ka Oblast'" WHERE country_id = @country_id AND name = "Sums 'ka Oblast'";
UPDATE IGNORE civicrm_state_province SET name = "Volyns'ka Oblast'" WHERE country_id = @country_id AND name = "Volyos'ka Oblast'";

-- Uruguay
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'UY' LIMIT 1);
UPDATE IGNORE civicrm_state_province SET name = 'Artigas' WHERE country_id = @country_id AND name = 'Artigsa';

-- Viet Nam
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'VN' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, '71', 'Dien Bien'),
(@country_id, '72', 'Dak Nong'),
(@country_id, '73', 'Hau Giang');

-- Yemen
SET @country_id := (SELECT id FROM civicrm_country WHERE iso_code = 'YE' LIMIT 1);
INSERT IGNORE INTO civicrm_state_province (country_id, abbreviation, name) VALUES
(@country_id, 'JA', 'Al Jawf'),
(@country_id, 'RA', 'Raymah'),
(@country_id, 'SA', "Amanat al 'Asimah"),
(@country_id, 'SU', 'Suqutra');

-- Ensure OptionValue boolean columns contain no NULLs before making them NOT NULL
UPDATE `civicrm_option_value` SET `is_default` = 0 WHERE `is_default` IS NULL;
UPDATE `civicrm_option_value` SET `is_optgroup` = 0 WHERE `is_optgroup` IS NULL;
UPDATE `civicrm_option_value` SET `is_reserved` = 0 WHERE `is_reserved` IS NULL;
UPDATE `civicrm_option_value` SET `is_active` = 0 WHERE `is_active` IS NULL;
UPDATE `civicrm_contribution_page` SET `is_partial_payment` = 0 WHERE `is_partial_payment` IS NULL;
UPDATE `civicrm_custom_field` SET `is_active` = 0 WHERE `is_active` IS NULL;
UPDATE `civicrm_extension` SET `is_active` = 0 WHERE `is_active` IS NULL;
UPDATE `civicrm_membership_type` SET `is_active` = 0 WHERE `is_active` IS NULL;

{* Catch-all for option-group paths still using the legacy permission *}
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/options/%'
  AND `url` != 'civicrm/admin/options/custom_search?reset=1'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` REGEXP '^civicrm/admin/options/(site_email_address|from_email_address|from_email)([?&]|$)';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data,administer CiviCRM system',
    `permission_operator` = 'AND'
WHERE `url` REGEXP '^civicrm/admin/options/safe_file_extension([?&]|$)';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data,administer CiviCase',
    `permission_operator` = 'AND'
WHERE `url` REGEXP '^civicrm/admin/options/(redaction_rule|case_status|encounter_medium)([?&]|$)';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data,administer CiviCampaign',
    `permission_operator` = 'AND'
WHERE `url` REGEXP '^civicrm/admin/options/(campaign_type|campaign_status|engagement_index)([?&]|$)';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` REGEXP '^civicrm/admin/options/(event_type|participant_role|participant_listing)([?&]|$)';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` REGEXP '^civicrm/admin/options/(payment_instrument|accept_creditcard|soft_credit_type)([?&]|$)';

UPDATE `civicrm_navigation`
SET `permission` = 'administer payment processors'
WHERE `url` LIKE 'civicrm/admin/paymentProcessor%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer payment processors',
    `permission_operator` = 'OR'
WHERE `name` IN ('Administer', 'System Settings')
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM';

-- Allow 'administer CiviCRM data' on Administer and its sub-parents that contain data option links (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer payment processors',
    `permission_operator` = 'OR'
WHERE `name` = 'Administer'
  AND `url` IS NULL
  AND `permission` IN ('administer CiviCRM', 'administer CiviCRM,administer payment processors');

UPDATE `civicrm_navigation` child
INNER JOIN `civicrm_navigation` parent ON child.`parent_id` = parent.`id`
SET child.`permission` = CASE child.`name`
  WHEN 'CiviCampaign' THEN 'administer CiviCampaign,administer CiviCRM data'
  WHEN 'CiviContribute' THEN 'access CiviContribute,administer CiviCRM data'
  WHEN 'CiviEvent' THEN 'access CiviEvent,administer CiviCRM data'
  WHEN 'CiviMail' THEN 'access CiviMail,administer CiviCRM data'
  WHEN 'CiviMember' THEN 'access CiviMember,administer CiviCRM data'
  ELSE 'administer CiviCRM data'
END
WHERE parent.`name` = 'Administer'
  AND parent.`url` IS NULL
  AND child.`url` IS NULL
  AND (
    (child.`name` IN ('Customize Data and Screens', 'Communications', 'Localization') AND child.`permission` = 'administer CiviCRM')
    OR (child.`name` = 'CiviCampaign' AND child.`permission` = 'administer CiviCampaign,administer CiviCRM')
    OR (child.`name` = 'CiviContribute' AND child.`permission` = 'access CiviContribute,administer CiviCRM')
    OR (child.`name` = 'CiviEvent' AND child.`permission` = 'access CiviEvent,administer CiviCRM')
    OR (child.`name` = 'CiviMail' AND child.`permission` = 'access CiviMail,administer CiviCRM')
    OR (child.`name` = 'CiviMember' AND child.`permission` = 'access CiviMember,administer CiviCRM')
  );

-- Headers, Footers, and Automated Messages: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/component?reset=1'
  AND `permission` = 'access CiviMail,administer CiviCRM';

-- Mail Accounts: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/mailSettings%'
  AND `permission` = 'access CiviMail,administer CiviCRM';

-- Event Templates: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,view event info,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` = 'civicrm/admin/eventTemplate?reset=1'
  AND `permission` IN ('access CiviEvent,edit all events', 'access CiviEvent,administer CiviCRM');

-- Membership Types and Membership Status Rules: menu items use the same permissions as the screens (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMember,administer CiviCRM data'
WHERE `url` IN ('civicrm/admin/member/membershipType?reset=1', 'civicrm/admin/member/membershipStatus?reset=1')
  AND `permission` = 'access CiviMember,administer CiviCRM';

-- Premiums: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/contribute/managePremiums?reset=1'
  AND `permission` = 'access CiviContribute,administer CiviCRM';

-- Financial Types: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data,view all contacts'
WHERE `url` = 'civicrm/admin/financial/financialType?reset=1'
  AND `permission` = 'access CiviContribute,administer CiviCRM';

-- Scheduled Jobs: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` = 'civicrm/admin/job?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Event Name Badge Layouts: menu item uses the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/badgelayout?reset=1'
  AND `permission` = 'access CiviEvent,administer CiviCRM';

-- Financial Accounts: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data,view all contacts'
WHERE `url` = 'civicrm/admin/financial/financialAccount?reset=1'
  AND `permission` = 'access CiviContribute,administer CiviCRM';

-- Personal Campaign Pages: the screen reads its page type filter from the URL fragment, and menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data'
WHERE `url` IN ('civicrm/admin/pcp?reset=1&page_type=contribute', 'civicrm/admin/pcp?reset=1&page_type=event')
  AND `permission` IN ('access CiviContribute,administer CiviCRM', 'access CiviEvent,administer CiviCRM');
UPDATE `civicrm_navigation`
SET `url` = REPLACE(`url`, '&page_type=', '#/?page_type=')
WHERE `url` IN ('civicrm/admin/pcp?reset=1&page_type=contribute', 'civicrm/admin/pcp?reset=1&page_type=event');

-- Survey Options and Custom Field Options: their displays move to the shared Administer_Option_Values search.
-- Mark them unmodified so the managed update moves them (local edits to these two displays are replaced).
UPDATE `civicrm_managed`
SET `entity_modified_date` = NULL
WHERE `entity_type` = 'SearchDisplay'
  AND `name` IN ('SavedSearch_Administer_Survey_Options_SearchDisplay_Administer_Survey_Options_Table', 'SavedSearch_Administer_Custom_Field_Options_SearchDisplay_Administer_Custom_Field_Options');

-- Relationship Types: menu item uses the same permission as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` = 'civicrm/admin/reltype?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Profiles: menu item uses the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data,manage event profiles',
    `permission_operator` = 'OR'
WHERE `url` = 'civicrm/admin/uf/group?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Navigation Menu: menu item uses the same permission as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` = 'civicrm/admin/menu?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Contribution Pages: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data'
WHERE `url` IN ('civicrm/admin/contribute?reset=1', 'civicrm/admin/contribute?reset=1&action=add', 'civicrm/admin/contribute/add?reset=1&action=add')
  AND `permission` = 'access CiviContribute,administer CiviCRM';

-- Schedule Reminders: menu item uses the same permission as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` = 'civicrm/admin/scheduleReminders?reset=1'
  AND `permission` = 'administer CiviCRM';

-- System settings forms and Extensions: menu items use the same permission as the screens (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` IN ('civicrm/admin/setting/component?reset=1', 'civicrm/admin/setting/debug?reset=1', 'civicrm/admin/setting/path?reset=1', 'civicrm/admin/setting/url?reset=1', 'civicrm/admin/setting/uf?reset=1', 'civicrm/admin/setting/mapping?reset=1', 'civicrm/admin/setting/misc?reset=1', 'civicrm/admin/setting/preferences/multisite?reset=1', 'civicrm/admin/setting/localization?reset=1', 'civicrm/admin/setting/date?reset=1', 'civicrm/admin/setting/smtp?reset=1', 'civicrm/admin/extensions?reset=1')
  AND `permission` = 'administer CiviCRM';

-- Let 'administer CiviCRM system' reach the system screens through their parent menus (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer CiviCRM system,administer payment processors'
WHERE `name` = 'Administer'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM,administer CiviCRM data,administer payment processors';

UPDATE `civicrm_navigation` child
INNER JOIN `civicrm_navigation` parent ON child.`parent_id` = parent.`id`
SET child.`permission` = IF(child.`name` = 'Localization', 'administer CiviCRM data,administer CiviCRM system', 'administer CiviCRM system,administer CiviCRM data,administer payment processors'),
    child.`permission_operator` = 'OR'
WHERE parent.`name` = 'Administer'
  AND parent.`url` IS NULL
  AND child.`url` IS NULL
  AND (
    (child.`name` = 'Localization' AND child.`permission` = 'administer CiviCRM data')
    OR (child.`name` = 'System Settings' AND child.`permission` = 'administer CiviCRM,administer payment processors')
  );

-- Mailer Settings and CiviMail Component Settings: menu items use the same permissions as the screens (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM system'
WHERE `url` IN ('civicrm/admin/mail?reset=1', 'civicrm/admin/setting/preferences/mailing?reset=1')
  AND `permission` = 'access CiviMail,administer CiviCRM';

-- Display Preferences, Search Preferences and Address Settings: menu items use the same permission as the screens (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` IN ('civicrm/admin/setting/preferences/display?reset=1', 'civicrm/admin/setting/search?reset=1', 'civicrm/admin/setting/preferences/address?reset=1')
  AND `permission` = 'administer CiviCRM';

-- Date Preferences: menu item uses the same permission as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` = 'civicrm/admin/setting/preferences/date?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Organization Address and Contact Info: menu item uses the same permission as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` = 'civicrm/admin/domain?action=update&reset=1'
  AND `permission` = 'administer CiviCRM';

-- Import/Export Mappings: menu item uses the same permission as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` = 'civicrm/admin/mapping?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Label Formats and Print Page (PDF) Formats: menu items use the same permission as the screens (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` IN ('civicrm/admin/labelFormats?reset=1', 'civicrm/admin/pdfFormats?reset=1')
  AND `permission` = 'administer CiviCRM';

-- Component settings: menu items use the same permissions as the screens (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` = 'civicrm/admin/setting/preferences/contribute?reset=1'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/setting/preferences/event?reset=1'
  AND `permission` = 'access CiviEvent,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMember,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/setting/preferences/member?reset=1'
  AND `permission` = 'access CiviMember,administer CiviCRM';

-- Message Templates: every menu item uses the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'edit message templates,edit user-driven message templates,edit system workflow message templates',
    `permission_operator` = 'OR'
WHERE `url` = 'civicrm/admin/messageTemplates?reset=1'
  AND `permission` = 'administer CiviCRM';

-- Manage Templates (reports): menu item uses the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer Reports,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` = 'civicrm/admin/report/options/report_template?reset=1'
  AND `permission` = 'administer Reports';

-- Custom Fields: menu item uses the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data,access all custom data',
    `permission_operator` = 'AND'
WHERE `url` = 'civicrm/admin/custom/group?reset=1'
  AND `permission` IN ('administer CiviCRM', 'administer CiviCRM data');
