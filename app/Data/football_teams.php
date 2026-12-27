<?php
declare(strict_types=1);

/**
 * Takım adı eşlemesi. Lig => [football-data adı => [ekranda görünen ad, openfootball adı]].
 * openfootball adları, iki kaynaktaki aynı tarihli ve aynı skorlu maçlarla doğrulandı.
 * Listede olmayan takım football-data adıyla kaydedilir.
 */
return [
    'E0' => [
        'Arsenal' => ['Arsenal', 'Arsenal FC'], 'Aston Villa' => ['Aston Villa', 'Aston Villa FC'],
        'Bournemouth' => ['Bournemouth', 'AFC Bournemouth'], 'Brentford' => ['Brentford', 'Brentford FC'],
        'Brighton' => ['Brighton', 'Brighton & Hove Albion FC'], 'Burnley' => ['Burnley', 'Burnley FC'],
        'Chelsea' => ['Chelsea', 'Chelsea FC'], 'Coventry' => ['Coventry City', 'Coventry City FC'],
        'Crystal Palace' => ['Crystal Palace', 'Crystal Palace FC'], 'Everton' => ['Everton', 'Everton FC'],
        'Fulham' => ['Fulham', 'Fulham FC'], 'Hull' => ['Hull City', 'Hull City AFC'],
        'Ipswich' => ['Ipswich Town', 'Ipswich Town FC'], 'Leeds' => ['Leeds United', 'Leeds United FC'],
        'Leicester' => ['Leicester City', null], 'Liverpool' => ['Liverpool', 'Liverpool FC'], 'Luton' => ['Luton Town', null],
        'Man City' => ['Manchester City', 'Manchester City FC'], 'Man United' => ['Manchester United', 'Manchester United FC'],
        'Newcastle' => ['Newcastle United', 'Newcastle United FC'], "Nott'm Forest" => ['Nottingham Forest', 'Nottingham Forest FC'],
        'Sunderland' => ['Sunderland', 'Sunderland AFC'], 'Tottenham' => ['Tottenham', 'Tottenham Hotspur FC'],
        'West Ham' => ['West Ham United', 'West Ham United FC'], 'Wolves' => ['Wolverhampton', 'Wolverhampton Wanderers FC'],
    ],
    'SP1' => [
        'Alaves' => ['Alavés', 'Deportivo Alavés'], 'Almeria' => ['Almería', null], 'Ath Bilbao' => ['Athletic Bilbao', 'Athletic Club'],
        'Ath Madrid' => ['Atlético Madrid', 'Club Atlético de Madrid'], 'Barcelona' => ['Barcelona', 'FC Barcelona'],
        'Betis' => ['Real Betis', 'Real Betis Balompié'], 'Cadiz' => ['Cádiz', null], 'Celta' => ['Celta Vigo', 'RC Celta de Vigo'],
        'Elche' => ['Elche', 'Elche CF'], 'Espanol' => ['Espanyol', 'RCD Espanyol de Barcelona'], 'Getafe' => ['Getafe', 'Getafe CF'],
        'Girona' => ['Girona', 'Girona FC'], 'La Coruna' => ['Deportivo La Coruña', 'RC Deportivo La Coruña'], 'Leganes' => ['Leganés', null],
        'Levante' => ['Levante', 'Levante UD'], 'Malaga' => ['Málaga', 'Málaga CF'], 'Mallorca' => ['Mallorca', 'RCD Mallorca'],
        'Osasuna' => ['Osasuna', 'CA Osasuna'], 'Oviedo' => ['Real Oviedo', 'Real Oviedo'], 'Real Madrid' => ['Real Madrid', 'Real Madrid CF'],
        'Santander' => ['Racing Santander', 'Real Racing Club de Santander'], 'Sevilla' => ['Sevilla', 'Sevilla FC'],
        'Sociedad' => ['Real Sociedad', 'Real Sociedad de Fútbol'], 'Valencia' => ['Valencia', 'Valencia CF'],
        'Vallecano' => ['Rayo Vallecano', 'Rayo Vallecano de Madrid'], 'Villarreal' => ['Villarreal', 'Villarreal CF'],
    ],
    'D1' => [
        'Augsburg' => ['Augsburg', 'FC Augsburg'], 'Bayern Munich' => ['Bayern Münih', 'FC Bayern München'],
        'Dortmund' => ['Borussia Dortmund', 'Borussia Dortmund'], 'Ein Frankfurt' => ['Eintracht Frankfurt', 'Eintracht Frankfurt'],
        'Elversberg' => ['Elversberg', 'SV 07 Elversberg'], 'FC Koln' => ['Köln', '1. FC Köln'], 'Freiburg' => ['Freiburg', 'SC Freiburg'],
        'Hamburg' => ['Hamburg', 'Hamburger SV'], 'Heidenheim' => ['Heidenheim', '1. FC Heidenheim 1846'],
        'Hoffenheim' => ['Hoffenheim', 'TSG 1899 Hoffenheim'], 'Leverkusen' => ['Bayer Leverkusen', 'Bayer 04 Leverkusen'],
        "M'gladbach" => ['Mönchengladbach', 'Borussia Mönchengladbach'], 'Mainz' => ['Mainz 05', '1. FSV Mainz 05'],
        'Paderborn' => ['Paderborn', 'SC Paderborn 07'], 'RB Leipzig' => ['RB Leipzig', 'RB Leipzig'],
        'Schalke 04' => ['Schalke 04', 'FC Schalke 04'], 'St Pauli' => ['St. Pauli', 'FC St. Pauli 1910'],
        'Stuttgart' => ['Stuttgart', 'VfB Stuttgart'], 'Union Berlin' => ['Union Berlin', '1. FC Union Berlin'],
        'Werder Bremen' => ['Werder Bremen', 'SV Werder Bremen'], 'Wolfsburg' => ['Wolfsburg', 'VfL Wolfsburg'],
    ],
    'I1' => [
        'Atalanta' => ['Atalanta', 'Atalanta BC'], 'Bologna' => ['Bologna', 'Bologna FC 1909'], 'Cagliari' => ['Cagliari', 'Cagliari Calcio'],
        'Como' => ['Como', 'Como 1907'], 'Cremonese' => ['Cremonese', 'US Cremonese'], 'Fiorentina' => ['Fiorentina', 'ACF Fiorentina'],
        'Frosinone' => ['Frosinone', 'Frosinone Calcio'], 'Genoa' => ['Genoa', 'Genoa CFC'], 'Inter' => ['Inter', 'FC Internazionale Milano'],
        'Juventus' => ['Juventus', 'Juventus FC'], 'Lazio' => ['Lazio', 'SS Lazio'], 'Lecce' => ['Lecce', 'US Lecce'],
        'Milan' => ['Milan', 'AC Milan'], 'Monza' => ['Monza', 'AC Monza'], 'Napoli' => ['Napoli', 'SSC Napoli'],
        'Parma' => ['Parma', 'Parma Calcio 1913'], 'Pisa' => ['Pisa', 'AC Pisa 1909'], 'Roma' => ['Roma', 'AS Roma'],
        'Sassuolo' => ['Sassuolo', 'US Sassuolo Calcio'], 'Torino' => ['Torino', 'Torino FC'], 'Udinese' => ['Udinese', 'Udinese Calcio'],
        'Venezia' => ['Venezia', 'Venezia FC'], 'Verona' => ['Hellas Verona', 'Hellas Verona FC'],
    ],
    'F1' => [
        'Angers' => ['Angers', 'Angers SCO'], 'Auxerre' => ['Auxerre', 'AJ Auxerre'], 'Brest' => ['Brest', 'Stade Brestois 29'],
        'Le Havre' => ['Le Havre', 'Le Havre AC'], 'Le Mans' => ['Le Mans', 'Le Mans FC'], 'Lens' => ['Lens', 'Racing Club de Lens'],
        'Lille' => ['Lille', 'Lille OSC'], 'Lorient' => ['Lorient', 'FC Lorient'], 'Lyon' => ['Lyon', 'Olympique Lyonnais'],
        'Marseille' => ['Marsilya', 'Olympique de Marseille'], 'Metz' => ['Metz', 'FC Metz'], 'Monaco' => ['Monaco', 'AS Monaco FC'],
        'Nantes' => ['Nantes', 'FC Nantes'], 'Nice' => ['Nice', 'OGC Nice'], 'Paris FC' => ['Paris FC', 'Paris FC'],
        'Paris SG' => ['Paris Saint-Germain', 'Paris Saint-Germain FC'], 'Rennes' => ['Rennes', 'Stade Rennais FC 1901'],
        'St Etienne' => ['Saint-Étienne', null], 'Strasbourg' => ['Strasbourg', 'RC Strasbourg Alsace'],
        'Toulouse' => ['Toulouse', 'Toulouse FC'], 'Troyes' => ['Troyes', 'ES Troyes AC'],
    ],
    'T1' => [
        'Ad. Demirspor' => ['Adana Demirspor', null], 'Alanyaspor' => ['Alanyaspor', 'Aytemiz Alanyaspor'], 'Amedspor' => ['Amedspor', 'Amed'],
        'Ankaragucu' => ['Ankaragücü', null], 'Besiktas' => ['Beşiktaş', 'Beşiktaş'], 'Buyuksehyr' => ['Başakşehir', 'İstanbul Başakşehir'],
        'Corum' => ['Çorum FK', 'Çorum'], 'Erzurumspor' => ['Erzurumspor', 'BB Erzurumspor'], 'Eyupspor' => ['Eyüpspor', 'Eyüpspor'],
        'Fenerbahce' => ['Fenerbahçe', 'Fenerbahçe'], 'Galatasaray' => ['Galatasaray', 'Galatasaray'], 'Gaziantep' => ['Gaziantep FK', 'Gaziantep FK'],
        'Genclerbirligi' => ['Gençlerbirliği', 'Gençlerbirligi'], 'Goztep' => ['Göztepe', 'Göztepe'], 'Istanbulspor' => ['İstanbulspor', null],
        'Karagumruk' => ['Fatih Karagümrük', null], 'Kasimpasa' => ['Kasımpaşa', 'Kasimpasa'], 'Kocaelispor' => ['Kocaelispor', 'Kocaelispor'],
        'Konyaspor' => ['Konyaspor', 'Atiker Konyaspor'], 'Rizespor' => ['Çaykur Rizespor', 'Çaykur Rizespor'],
        'Samsunspor' => ['Samsunspor', 'Samsunspor'], 'Trabzonspor' => ['Trabzonspor', 'Trabzonspor'],
    ],
];
