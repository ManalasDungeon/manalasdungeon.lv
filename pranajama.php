<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
/**
 * Prānājāma / Pranayama — joogan hengitysharjoitukset lootusohjaimella (kolmikielinen lv/en/fi).
 * Kieli: ?lang=en / ?lang=fi, oletus lv. Harjoitus: ?t=<tunniste> (oletus dirga); JS vaihtaa harjoituksen
 * ilman uutta latausta ja päivittää osoitteen. Linkitetty joogasivulta.
 * Lootus (pranajama.js) avautuu sisäänhengityksellä, pysyy auki pidätyksen ajan ja sulkeutuu uloshengityksellä;
 * sama lootuskuvio kuin etusivun Flow-teeman hengitysohjaimessa. Tausta: Manan kuva Vidzemen rannikolta.
 */

/* ---- Kieli ---- */
$lang = $_GET['lang'] ?? SITE_DEFAULT_LANG;
if (!in_array($lang, SITE_LANGS, true)) { $lang = SITE_DEFAULT_LANG; }

function pj_url(string $lg, string $t = ''): string
{
    $url = page_url('pranajama', $lg);
    return $t === '' ? $url : $url . (str_contains($url, '?') ? '&' : '?') . 't=' . rawurlencode($t);
}

/**
 * Harjoitusten rytmi sekunteina (tahti 1). Vaiheet: in = sisään (lootus aukeaa), out = ulos (sulkeutuu),
 * pida = pidätys keuhkot täynnä, tyhja = pidätys tyhjänä. 'pidatys' = vaihe kuuluu pidätyksiin (kytkettävissä pois),
 * 'osa' = vaiheen alateksti (kielitekstien 'osat'-avain), 'puoli' = sierain (-1 vasen, 1 oikea), 'humina' = bhramarin hurina.
 * 'pidatykset': null = ei pidätyksiä, true/false = kytkimen oletusasento.
 */
const PJ_TEKNIIKAT = [
    'dirga' => ['nimi' => 'Dīrgha prāṇāyāma', 'pidatykset' => null, 'vaiheet' => [
        ['k' => 'in', 's' => 6, 'osa' => 'sisaan'], ['k' => 'out', 's' => 6, 'osa' => 'ulos'],
    ]],
    'sama-vritti' => ['nimi' => 'Sama vṛtti', 'pidatykset' => true, 'vaiheet' => [
        ['k' => 'in', 's' => 4], ['k' => 'pida', 's' => 4, 'pidatys' => true],
        ['k' => 'out', 's' => 4], ['k' => 'tyhja', 's' => 4, 'pidatys' => true],
    ]],
    'ujjayi' => ['nimi' => 'Ujjāyī', 'pidatykset' => null, 'vaiheet' => [
        ['k' => 'in', 's' => 5], ['k' => 'out', 's' => 6],
    ]],
    'bhramari' => ['nimi' => 'Bhrāmarī', 'pidatykset' => null, 'vaiheet' => [
        ['k' => 'in', 's' => 4], ['k' => 'out', 's' => 8, 'osa' => 'ulos', 'humina' => true],
    ]],
    'chandra-bhedana' => ['nimi' => 'Chandra bhedana', 'pidatykset' => false, 'vaiheet' => [
        ['k' => 'in', 's' => 4, 'osa' => 'sisaan', 'puoli' => -1], ['k' => 'pida', 's' => 4, 'pidatys' => true],
        ['k' => 'out', 's' => 6, 'osa' => 'ulos', 'puoli' => 1],
    ]],
];

/* ---- Käännökset ---- */
$TT = [
  'lv' => [
    'loc'   => 'lv_LV',
    'title' => 'Prānājāma: jogas elpošana ar lotosa ritmu — Manalas Dungeon',
    'desc'  => 'Pieci jogas elpošanas vingrinājumi – dīrgha, sama vritti, udžaji, bhrāmarī un čandra bhedana – ar norādījumiem. Lotoss rāda ritmu: ieelpa, aizture un izelpa.',
    'joga'  => 'Joga',
    'eyebrow' => 'Prānājāma · elpas vadīšana',
    'h1'    => 'Prānājāma',
    'lead'  => 'Prāna ir dzīvības spēks, ājāma – tā paplašināšana. Izvēlies vingrinājumu augšmalā, apsēdies ērti un iedarbini lotosu: tas atveras ar ieelpu un aizveras ar izelpu.',
    'ui' => [
      'start' => 'Sākt vingrinājumu', 'pause' => 'Apturēt vingrinājumu',
      'hint' => 'Pieskaries lotosam, lai sāktu', 'paused' => 'Pauze – pieskaries, lai turpinātu',
      'in' => 'Ieelpa', 'out' => 'Izelpa', 'pida' => 'Aizture', 'tyhja' => 'Aizture tukšā',
      'tempo' => 'Elpas garums', 'shorter' => 'Īsāka elpa', 'longer' => 'Garāka elpa',
      'holds' => 'Aiztures', 'round' => 'Aplis', 'elapsed' => 'Laiks', 'guide' => 'Norādījumi',
      'nav' => 'Elpošanas vingrinājumi', 'show_nav' => 'Rādīt vingrinājumus',
    ],
    'ohje_h' => 'Kā to darīt', 'vaikutus' => 'Iedarbība', 'huom' => 'Ievēro',
    'safety' => 'Elpo vienmēr bez piepūles. Ja sāk reibt galva vai kļūst neērti, atgriezies pie parastas elpošanas. Grūtniecības laikā, kā arī sirds un asinsspiediena slimību gadījumā izlaid aiztures un vajadzības gadījumā konsultējies ar ārstu vai jogas skolotāju.',
    'tek' => [
      'dirga' => [
        'tr' => 'Trīsdaļīgā elpa',
        'lead' => 'Dīrgha nozīmē „gara”. Pilnā jogas elpa piepilda plaušas no apakšas uz augšu trīs daļās: vēders, ribas, krūtis. Labs sākums visiem pārējiem vingrinājumiem.',
        'ohje' => [
          'Sēdi taisnu muguru vai apgulies uz muguras. Sākumā novieto vienu roku uz vēdera, otru uz krūtīm.',
          'Elpo caur degunu. Ļauj ieelpai vispirms piepildīt vēderu – roka paceļas.',
          'Turpini to pašu ieelpu: ribas izplešas uz sāniem, un beigās paceļas krūšu augšdaļa zem atslēgas kauliem.',
          'Izelpo pretējā secībā: krūtis, ribas un pēdējais vēders. Beigās viegli ievelc nabu mugurkaula virzienā.',
          'Elpa paliek maiga un nepārtraukta kā vilnis. Turpini 5–10 elpas vai dažas minūtes.',
        ],
        'vaikutus' => 'Nomierina, padziļina elpu un māca izmantot visu plaušu tilpumu.',
        'huom' => 'Nepiepildi plaušas ar varu līdz galam – pietiek ar apmēram 80 procentiem.',
        'osat' => ['sisaan' => ['vēders', 'ribas', 'krūtis'], 'ulos' => ['krūtis', 'ribas', 'vēders']],
      ],
      'sama-vritti' => [
        'tr' => 'Vienmērīgā elpa',
        'lead' => 'Sama nozīmē „vienāds”, vṛtti – „kustība”. Ieelpa un izelpa ir vienlīdz garas, un aiztures padara ritmu par kvadrātu – tāpēc to sauc arī par kvadrātelpošanu.',
        'ohje' => [
          'Sēdi ērti, mugura taisna, pleci atslābināti. Elpo caur degunu.',
          'Ieelpo četrās skaitēs.',
          'Aizturi elpu četras skaites ar pilnām plaušām – rīkle un seja atslābinātas.',
          'Izelpo četrās skaitēs.',
          'Aizturi četras skaites ar tukšām plaušām un tad sāc nākamo apli.',
        ],
        'vaikutus' => 'Līdzsvaro un koncentrē prātu; noder pirms saspringtas situācijas.',
        'huom' => 'Ja aiztures šķiet smagas, izslēdz tās un elpo tikai vienmērīgi iekšā un ārā. Ritmu var pakāpeniski pagarināt.',
        'osat' => [],
      ],
      'ujjayi' => [
        'tr' => 'Uzvarošā elpa',
        'lead' => 'Ujjāyī nozīmē „uzvarošs”. Viegli sašaurināta balss sprauga piešķir elpai klusu šalkoņu, kas atgādina jūras viļņus. Vinyasas praksē udžaji elpa nosaka kustības ritmu.',
        'ohje' => [
          'Sēdi taisnu muguru. Elpo caur degunu, mute aizvērta.',
          'Nedaudz sašaurini rīkli, it kā ar aizvērtu muti gribētu aizsvīdināt spoguli. Elpai rodas maiga, šalcoša skaņa.',
          'Ieelpo vienmērīgi un klausies skaņā – to dzirdi tu un blakus sēdošais, ne visa telpa.',
          'Izelpo ar to pašu skaņu, nedaudz ilgāk nekā ieelpā.',
          'Seja, žoklis un pleci paliek atslābināti. Turpini dažas minūtes.',
        ],
        'vaikutus' => 'Silda, nomierina un palīdz noturēt uzmanību pie elpas arī kustībā.',
        'huom' => 'Skaņa rodas rīklē, nevis degunā. Ja rīkle saspringst vai sāk reibt galva, atgriezies pie parastas elpošanas.',
        'osat' => [],
      ],
      'bhramari' => [
        'tr' => 'Bites elpa',
        'lead' => 'Bhramara ir melnā bite. Izelpu veic ar zemu dūkoņu, kuras vibrācija jūtama sejā un galvā.',
        'ohje' => [
          'Sēdi taisnu muguru un aizver acis. Lūpas viegli aizvērtas, zobi nedaudz atvirzīti.',
          'Ja vēlies, aizver ausis, ar rādītājpirkstiem viegli piespiežot auss skrimslīti (tragus).',
          'Ieelpo caur degunu.',
          'Izelpo lēnām un vienlaikus dūc zemu „mmm” kā bite. Sajūti vibrāciju.',
          'Atkārto 5–10 reizes un beigās brīdi pasēdi klusumā.',
        ],
        'vaikutus' => 'Nomierina nervu sistēmu un apklusina prātu; piemērota vakarā pirms miega.',
        'huom' => 'Vingrinies sēdus, nevis guļus. Izlaid vingrinājumu ausu iekaisuma laikā.',
        'osat' => ['ulos' => ['mmm']],
      ],
      'chandra-bhedana' => [
        'tr' => 'Mēness elpa',
        'lead' => 'Čandra ir mēness. Ieelpa vienmēr notiek caur kreiso nāsi, ko tradīcija saista ar mēnesi un vēsumu, bet izelpa – caur labo.',
        'ohje' => [
          'Sēdi taisnu muguru. Saliec labās rokas rādītājpirkstu un vidējo pirkstu pret plaukstu (višnu mudra): īkšķis aizver labo nāsi, zeltnesis – kreiso.',
          'Aizver labo nāsi ar īkšķi un ieelpo caur kreiso nāsi.',
          'Ja vēlies, brīdi aizturi elpu ar abām nāsīm aizvērtām (slēdzis „Aiztures”).',
          'Aizver kreiso nāsi ar zeltnesi, atver labo un izelpo caur labo nāsi.',
          'Katru apli atkal sāc ar kreiso nāsi. Turpini 5–10 apļus.',
        ],
        'vaikutus' => 'Atvēsina un nomierina; piemērota vakaram un karstai dienai.',
        'huom' => 'Ja tev ir zems asinsspiediens, esi saaukstējies vai garastāvoklis ir nomākts, labāk izvēlies citu vingrinājumu.',
        'osat' => ['sisaan' => ['kreisā nāss'], 'ulos' => ['labā nāss']],
      ],
    ],
    'kuva' => 'Fons: Vidzemes piekraste, foto Marko Nakari',
  ],
  'en' => [
    'loc'   => 'en_GB',
    'title' => 'Pranayama: yogic breathing with a lotus guide — Manalas Dungeon',
    'desc'  => 'Five yogic breathing exercises – dirgha, sama vritti, ujjayi, bhramari and chandra bhedana – with instructions. The lotus keeps the rhythm: inhale, hold and exhale.',
    'joga'  => 'Yoga',
    'eyebrow' => 'Prāṇāyāma · guiding the breath',
    'h1'    => 'Pranayama',
    'lead'  => 'Prāṇa is life force, āyāma its expansion. Pick an exercise at the top, sit comfortably and start the lotus: it opens as you breathe in and closes as you breathe out.',
    'ui' => [
      'start' => 'Start the exercise', 'pause' => 'Pause the exercise',
      'hint' => 'Tap the lotus to begin', 'paused' => 'Paused – tap to continue',
      'in' => 'Inhale', 'out' => 'Exhale', 'pida' => 'Hold', 'tyhja' => 'Hold empty',
      'tempo' => 'Breath length', 'shorter' => 'Shorter breath', 'longer' => 'Longer breath',
      'holds' => 'Holds', 'round' => 'Round', 'elapsed' => 'Time', 'guide' => 'Instructions',
      'nav' => 'Breathing exercises', 'show_nav' => 'Show exercises',
    ],
    'ohje_h' => 'How to do it', 'vaikutus' => 'Effect', 'huom' => 'Note',
    'safety' => 'Never force the breath. If you feel dizzy or uncomfortable, return to normal breathing. During pregnancy and with heart or blood pressure conditions, leave out the holds and, if needed, ask a doctor or a yoga teacher.',
    'tek' => [
      'dirga' => [
        'tr' => 'Three-part breath',
        'lead' => 'Dīrgha means long. The complete yogic breath fills the lungs from the bottom up in three parts: belly, ribs, chest. A good start for all the other exercises.',
        'ohje' => [
          'Sit with a straight back or lie on your back. At first, place one hand on your belly and the other on your chest.',
          'Breathe through your nose. Let the inhale fill the belly first – the hand rises.',
          'Continue the same breath: the ribs widen to the sides, and finally the upper chest lifts under the collarbones.',
          'Exhale in reverse order: chest, ribs and the belly last. At the end, gently draw the navel towards the spine.',
          'Keep the breath soft and unbroken, like a wave. Continue for 5–10 breaths or a few minutes.',
        ],
        'vaikutus' => 'Calms, deepens the breath and teaches you to use the full capacity of the lungs.',
        'huom' => 'Don’t force the lungs to their limit – about 80 percent is enough.',
        'osat' => ['sisaan' => ['belly', 'ribs', 'chest'], 'ulos' => ['chest', 'ribs', 'belly']],
      ],
      'sama-vritti' => [
        'tr' => 'Equal breathing',
        'lead' => 'Sama means equal, vṛtti movement. The inhale and exhale are the same length, and the holds turn the rhythm into a square – which is why it is also called box breathing.',
        'ohje' => [
          'Sit comfortably with a straight back and relaxed shoulders. Breathe through your nose.',
          'Inhale for a count of four.',
          'Hold the breath for four counts with full lungs – throat and face relaxed.',
          'Exhale for a count of four.',
          'Hold for four counts with empty lungs, then begin the next round.',
        ],
        'vaikutus' => 'Balances and focuses the mind; works well before a stressful situation.',
        'huom' => 'If the holds feel heavy, switch them off and simply breathe evenly in and out. You can lengthen the rhythm gradually.',
        'osat' => [],
      ],
      'ujjayi' => [
        'tr' => 'Victorious breath',
        'lead' => 'Ujjāyī means victorious. A slight narrowing of the glottis gives the breath a quiet rushing sound, like ocean waves. In vinyasa, ujjayi sets the pace of movement.',
        'ohje' => [
          'Sit with a straight back. Breathe through your nose with your mouth closed.',
          'Narrow the back of your throat slightly, as if fogging a mirror with your mouth shut. The breath takes on a soft, rushing sound.',
          'Inhale evenly and listen to the sound – you and the person next to you can hear it, not the whole room.',
          'Exhale with the same sound, a little longer than the inhale.',
          'Keep your face, jaw and shoulders relaxed. Continue for a few minutes.',
        ],
        'vaikutus' => 'Warms, calms and helps keep your attention on the breath, even in movement.',
        'huom' => 'The sound comes from the throat, not the nose. If your throat tightens or you feel dizzy, return to normal breathing.',
        'osat' => [],
      ],
      'bhramari' => [
        'tr' => 'Bee breath',
        'lead' => 'Bhramara is the black bee. You exhale with a low hum whose vibration you can feel in your face and head.',
        'ohje' => [
          'Sit with a straight back and close your eyes. Lips gently closed, teeth slightly apart.',
          'If you like, close your ears by gently pressing the small flap of cartilage (tragus) with your index fingers.',
          'Inhale through your nose.',
          'Exhale slowly while humming a low “mmm” like a bee. Feel the vibration.',
          'Repeat 5–10 times and finally sit quietly for a moment.',
        ],
        'vaikutus' => 'Soothes the nervous system and quiets the mind; good in the evening before sleep.',
        'huom' => 'Practise sitting, not lying down. Skip it if you have an ear infection.',
        'osat' => ['ulos' => ['mmm']],
      ],
      'chandra-bhedana' => [
        'tr' => 'Moon-piercing breath',
        'lead' => 'Chandra is the moon. You always inhale through the left nostril, which tradition links with the moon and coolness, and exhale through the right.',
        'ohje' => [
          'Sit with a straight back. Fold the index and middle fingers of your right hand towards the palm (vishnu mudra): the thumb closes the right nostril, the ring finger the left.',
          'Close the right nostril with your thumb and inhale through the left nostril.',
          'If you like, hold briefly with both nostrils closed (the Holds switch).',
          'Close the left nostril with your ring finger, open the right and exhale through the right nostril.',
          'Start every round from the left again. Continue for 5–10 rounds.',
        ],
        'vaikutus' => 'Cools and calms; suits the evening and a hot day.',
        'huom' => 'If your blood pressure is low, you have a cold or your mood is low, choose another exercise instead.',
        'osat' => ['sisaan' => ['left nostril'], 'ulos' => ['right nostril']],
      ],
    ],
    'kuva' => 'Background: the Vidzeme coast, photo by Marko Nakari',
  ],
  'fi' => [
    'loc'   => 'fi_FI',
    'title' => 'Pranayama: joogahengitys lootusohjaimella — Manalas Dungeon',
    'desc'  => 'Viisi joogan hengitysharjoitusta – dirgha, sama vritti, ujjayi, bhramari ja chandra bhedana – ohjeineen. Lootus näyttää tahdin: sisään, pidätys ja ulos.',
    'joga'  => 'Jooga',
    'eyebrow' => 'Prāṇāyāma · hengityksen ohjaus',
    'h1'    => 'Pranayama',
    'lead'  => 'Prāṇa on elinvoima, āyāma sen laajentaminen. Valitse harjoitus yläreunasta, istu mukavasti ja käynnistä lootus: se avautuu sisäänhengityksellä ja sulkeutuu uloshengityksellä.',
    'ui' => [
      'start' => 'Aloita harjoitus', 'pause' => 'Keskeytä harjoitus',
      'hint' => 'Napauta lootusta aloittaaksesi', 'paused' => 'Tauko – jatka napauttamalla',
      'in' => 'Sisään', 'out' => 'Ulos', 'pida' => 'Pidätä', 'tyhja' => 'Pidätä tyhjänä',
      'tempo' => 'Hengityksen pituus', 'shorter' => 'Lyhyempi hengitys', 'longer' => 'Pidempi hengitys',
      'holds' => 'Pidätykset', 'round' => 'Kierros', 'elapsed' => 'Aika', 'guide' => 'Ohje',
      'nav' => 'Hengitysharjoitukset', 'show_nav' => 'Näytä harjoitukset',
    ],
    'ohje_h' => 'Näin teet sen', 'vaikutus' => 'Vaikutus', 'huom' => 'Huomioi',
    'safety' => 'Hengitä aina pakottamatta. Jos alkaa huimata tai olo käy epämukavaksi, palaa tavalliseen hengitykseen. Raskauden aikana sekä sydän- ja verenpainesairauksissa jätä pidätykset pois ja kysy tarvittaessa lääkäriltä tai joogaopettajalta.',
    'tek' => [
      'dirga' => [
        'tr' => 'Kolmiosainen hengitys',
        'lead' => 'Dīrgha tarkoittaa pitkää. Täysi joogahengitys täyttää keuhkot alhaalta ylös kolmessa osassa: vatsa, kylkikaaret, rintakehä. Hyvä aloitus kaikille muille harjoituksille.',
        'ohje' => [
          'Istu selkä suorana tai asetu selinmakuulle. Aseta aluksi toinen käsi vatsalle ja toinen rintakehälle.',
          'Hengitä nenän kautta. Anna sisäänhengityksen täyttää ensin vatsa – käsi kohoaa.',
          'Jatka samaa hengitystä: kylkikaaret laajenevat sivuille ja lopuksi rintakehän yläosa nousee solisluiden alle.',
          'Hengitä ulos päinvastaisessa järjestyksessä: rintakehä, kyljet ja viimeisenä vatsa. Vedä lopussa napaa kevyesti selkärankaa kohti.',
          'Pidä hengitys pehmeänä ja katkeamattomana kuin aalto. Jatka 5–10 hengitystä tai muutaman minuutin ajan.',
        ],
        'vaikutus' => 'Rauhoittaa, syventää hengitystä ja opettaa käyttämään koko keuhkojen tilavuuden.',
        'huom' => 'Älä täytä keuhkoja väkisin äärimmilleen – noin 80 prosenttia riittää.',
        'osat' => ['sisaan' => ['vatsa', 'kyljet', 'rintakehä'], 'ulos' => ['rintakehä', 'kyljet', 'vatsa']],
      ],
      'sama-vritti' => [
        'tr' => 'Tasainen hengitys',
        'lead' => 'Sama tarkoittaa samaa, vṛtti liikettä. Sisään- ja uloshengitys ovat yhtä pitkiä, ja pidätykset tekevät rytmistä neliön – siksi sitä kutsutaan myös laatikkohengitykseksi.',
        'ohje' => [
          'Istu mukavasti, selkä suorana ja hartiat rentoina. Hengitä nenän kautta.',
          'Hengitä sisään neljän laskun ajan.',
          'Pidätä hengitystä neljän laskun ajan keuhkot täynnä – kurkku ja kasvot rentoina.',
          'Hengitä ulos neljän laskun ajan.',
          'Pidätä neljän laskun ajan keuhkot tyhjinä ja aloita sitten uusi kierros.',
        ],
        'vaikutus' => 'Tasapainottaa ja keskittää mieltä; toimii hyvin jännittävän tilanteen edellä.',
        'huom' => 'Jos pidätykset tuntuvat raskailta, kytke ne pois ja hengitä pelkästään tasaisesti sisään ja ulos. Tahtia voi pidentää vähitellen.',
        'osat' => [],
      ],
      'ujjayi' => [
        'tr' => 'Voittoisa hengitys',
        'lead' => 'Ujjāyī tarkoittaa voittoisaa. Kurkunpään kevyt supistus antaa hengitykselle hiljaisen kohinan, joka muistuttaa meren aaltoja. Vinyasassa ujjayi tahdittaa liikettä.',
        'ohje' => [
          'Istu selkä suorana. Hengitä nenän kautta, suu kiinni.',
          'Supista kurkunpäätä hieman, kuin huurruttaisit peiliä suu suljettuna. Hengitys saa pehmeän, kohisevan äänen.',
          'Hengitä sisään tasaisesti ja kuuntele ääntä – sen kuulet sinä ja vieressä istuva, ei koko huone.',
          'Hengitä ulos samalla äänellä hieman sisäänhengitystä pidempään.',
          'Pidä kasvot, leuka ja hartiat rentoina. Jatka muutaman minuutin ajan.',
        ],
        'vaikutus' => 'Lämmittää, rauhoittaa ja auttaa pitämään huomion hengityksessä myös liikkeessä.',
        'huom' => 'Ääni syntyy kurkussa, ei nenässä. Jos kurkku kiristyy tai alkaa huimata, palaa tavalliseen hengitykseen.',
        'osat' => [],
      ],
      'bhramari' => [
        'tr' => 'Mehiläishengitys',
        'lead' => 'Bhramara on musta mehiläinen. Uloshengitys tehdään matalana huminana, jonka värähtely tuntuu kasvoissa ja päässä.',
        'ohje' => [
          'Istu selkä suorana ja sulje silmät. Huulet ovat kevyesti kiinni, hampaat irti toisistaan.',
          'Halutessasi sulje korvat painamalla etusormilla kevyesti korvan edessä olevaa rustoa (tragus).',
          'Hengitä sisään nenän kautta.',
          'Hengitä ulos hitaasti ja humise samalla matalaa ”mmm”-ääntä kuin mehiläinen. Tunne värähtely.',
          'Toista 5–10 kertaa ja istu lopuksi hetki hiljaa.',
        ],
        'vaikutus' => 'Rauhoittaa hermostoa ja hiljentää mieltä; sopii illalla ennen nukkumaanmenoa.',
        'huom' => 'Harjoittele istuen, ei makuulla. Jätä väliin korvatulehduksen aikana.',
        'osat' => ['ulos' => ['mmm']],
      ],
      'chandra-bhedana' => [
        'tr' => 'Kuun läpäisevä hengitys',
        'lead' => 'Chandra on kuu. Sisäänhengitys kulkee aina vasemman sieraimen kautta, joka perinteessä liitetään kuuhun ja viileyteen, ja uloshengitys oikean kautta.',
        'ohje' => [
          'Istu selkä suorana. Taivuta oikean käden etu- ja keskisormi kämmentä vasten (vishnu mudra): peukalo sulkee oikean sieraimen, nimetön vasemman.',
          'Sulje oikea sierain peukalolla ja hengitä sisään vasemman sieraimen kautta.',
          'Halutessasi pidätä hetki molemmat sieraimet suljettuina (Pidätykset-kytkin).',
          'Sulje vasen sierain nimettömällä, avaa oikea ja hengitä ulos oikean kautta.',
          'Aloita jokainen kierros taas vasemmalta. Jatka 5–10 kierrosta.',
        ],
        'vaikutus' => 'Viilentää ja rauhoittaa; sopii illalle ja kuumaan päivään.',
        'huom' => 'Jos verenpaineesi on matala, olet flunssassa tai mieliala on painunut, valitse mieluummin jokin muu harjoitus.',
        'osat' => ['sisaan' => ['vasen sierain'], 'ulos' => ['oikea sierain']],
      ],
    ],
    'kuva' => 'Tausta: Vidzemen rannikko, kuva Marko Nakari',
  ],
];
$T = $TT[$lang];

/* ---- Valittu harjoitus (?t=), oletus ensimmäinen ---- */
$aktiivinen = (string) ($_GET['t'] ?? '');
if (!isset(PJ_TEKNIIKAT[$aktiivinen])) { $aktiivinen = array_key_first(PJ_TEKNIIKAT); }

/** Rytmin lyhyt merkintä, esim. "4 · 4 · 4 · 4" (pidätykset mukana, jos ne ovat käytössä oletuksena). */
function pj_kuvio(array $tek): string
{
    $osat = [];
    foreach ($tek['vaiheet'] as $v) {
        if (!empty($v['pidatys']) && $tek['pidatykset'] !== true) { continue; }
        $osat[] = $v['s'];
    }
    return implode(' · ', $osat);
}

/* JS:lle: rytmit + tämän kielen sanat (vaiheiden alatekstit valmiiksi kielen mukaan) */
$jsTek = [];
foreach (PJ_TEKNIIKAT as $id => $tek) {
    $vaiheet = [];
    foreach ($tek['vaiheet'] as $v) {
        $v['osat'] = isset($v['osa']) ? ($T['tek'][$id]['osat'][$v['osa']] ?? []) : [];
        unset($v['osa']);
        $vaiheet[] = $v;
    }
    $jsTek[$id] = ['nimi' => $tek['nimi'], 'tr' => $T['tek'][$id]['tr'], 'pidatykset' => $tek['pidatykset'], 'vaiheet' => $vaiheet, 'url' => pj_url($lang, $id)];
}
$jsData = json_encode(['tek' => $jsTek, 'ui' => $T['ui']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$joogaUrl = page_url('joga', $lang);
$valittu = PJ_TEKNIIKAT[$aktiivinen];
$ogImage = jakokuva_ulkoinen('images/pranajama_og.jpg');   // GitHubin kautta (LinkedIn)
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <?= head_analytics('    ') ?>
    <title><?= h($T['title']) ?></title>
    <meta name="description" content="<?= h($T['desc']) ?>">
    <meta name="author" content="Marko Nakari">
    <meta name="robots" content="index, follow">
    <?= teemavari() ?>
    <?= head_alternates('pj_url', $lang, '    ') ?>
    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Manalas Dungeon">
    <meta name="title" property="og:title" content="<?= h($T['title']) ?>">
    <meta name="description" property="og:description" content="<?= h($T['desc']) ?>">
    <meta property="og:url" content="<?= h(pj_url($lang)) ?>">
    <meta name="image" property="og:image" content="<?= h($ogImage) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:locale" content="<?= h($T['loc']) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= h($ogImage) ?>">
    <?= sivu_ld('WebPage', explode(' — ', $T['title'])[0], $T['desc'], pj_url($lang), $lang, [[$T['joga'], $joogaUrl]], ['about' => ['@type' => 'Thing', 'name' => 'Prāṇāyāma']]) ?>

    <?= head_fonts('playfair-display-latin-wght-normal.woff2', '    ') ?>    <link rel="stylesheet" href="/<?= h(asset('pranajama.css')) ?>">
    <script src="/<?= h(asset('pranajama.js')) ?>" defer></script>
</head>
<body class="pj-body">
<?= ohituslinkki($lang) ?>
    <div class="pj-tausta" aria-hidden="true"></div>

    <!-- Yläreuna: paluu joogasivulle, harjoitukset ja kielivalitsin. Piiloutuu, kun osoitin viedään pois
         tai harjoitus alkaa; palaa, kun osoitin tuodaan yläreunaan, näppäimistöfokuksella tai kahvasta. -->
    <header class="pj-yla" id="pj-yla">
        <?= takaisin_linkki($joogaUrl, $T['joga'], 'tumma', 'pj-paluu') ?>
        <nav class="pj-tekniikat" aria-label="<?= h($T['ui']['nav']) ?>">
            <?php foreach (PJ_TEKNIIKAT as $id => $tek): ?>
            <a class="pj-tek" href="<?= h(pj_url($lang, $id)) ?>" data-tek="<?= h($id) ?>"<?= $id === $aktiivinen ? ' aria-current="page"' : '' ?>>
                <span class="pj-tek__nimi" lang="sa-Latn"><?= h($tek['nimi']) ?></span>
                <span class="pj-tek__tr"><?= h($T['tek'][$id]['tr']) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <?= kielivalitsin($lang, fn(string $lg): string => pj_url($lg, $aktiivinen === array_key_first(PJ_TEKNIIKAT) ? '' : $aktiivinen), 'tumma', 'pj-kieli') ?>
    </header>
    <button class="pj-kahva" type="button" aria-controls="pj-yla" aria-expanded="true" hidden>
        <span aria-hidden="true">&#8964;</span> <?= h($T['ui']['show_nav']) ?>
    </button>

    <main id="sisalto" tabindex="-1" class="pj-main" data-pranajama="<?= h($jsData) ?>" data-aktiivinen="<?= h($aktiivinen) ?>">

        <!-- ===== Harjoitus: lootusohjain ===== -->
        <section class="pj-harjoitus" aria-labelledby="pj-otsikko">
            <div class="pj-johdanto">
                <p class="pj-eyebrow"><?= h($T['eyebrow']) ?></p>
                <h1 class="pj-otsikko" id="pj-otsikko"><?= h($T['h1']) ?></h1>
                <p class="pj-lead"><?= h($T['lead']) ?></p>
            </div>

            <div class="pj-ohjain" data-tila="valmis">
                <h2 class="pj-tekniikka">
                    <span class="pj-tekniikka__nimi" lang="sa-Latn"><?= h($valittu['nimi']) ?></span>
                    <span class="pj-tekniikka__tr"><?= h($T['tek'][$aktiivinen]['tr']) ?></span>
                </h2>
                <p class="pj-kuvio" aria-hidden="true"><?= h(pj_kuvio($valittu)) ?></p>

                <button class="pj-lootus" type="button" aria-pressed="false" aria-label="<?= h($T['ui']['start']) ?>" aria-describedby="pj-vaihe">
                    <span class="pj-lootus__rengas"></span><span class="pj-lootus__rengas"></span><span class="pj-lootus__rengas"></span>
                    <span class="pj-lootus__ydin"></span>
                    <svg class="pj-lootus__kukka" viewBox="-50 -50 100 100" aria-hidden="true" focusable="false">
                        <path class="l-vesi" d="M-34,25 Q-17,21 0,25 T34,25"/>
                        <g class="l-ulko l-v"><path d="M0,18 C-22,19 -39,8 -43,-7 C-27,-9 -10,1 0,18 Z"/></g>
                        <g class="l-ulko l-o"><path d="M0,18 C22,19 39,8 43,-7 C27,-9 10,1 0,18 Z"/></g>
                        <g class="l-sisa l-v"><path d="M0,18 C-16,10 -26,-7 -24,-23 C-12,-15 -3,-2 0,18 Z"/></g>
                        <g class="l-sisa l-o"><path d="M0,18 C16,10 26,-7 24,-23 C12,-15 3,-2 0,18 Z"/></g>
                        <g class="l-keski"><path d="M0,18 C-11,5 -11,-14 0,-31 C11,-14 11,5 0,18 Z"/><path class="l-suoni" d="M0,14 L0,-22"/></g>
                    </svg>
                </button>

                <p class="pj-vaihe" id="pj-vaihe">
                    <span class="pj-vaihe__sana"><?= h($T['ui']['hint']) ?></span>
                    <span class="pj-vaihe__osa"></span>
                    <span class="pj-vaihe__luku" aria-hidden="true"></span>
                </p>
                <p class="pj-ilmoitus" role="status" aria-live="polite"></p>

                <div class="pj-saadot">
                    <div class="pj-tahti" role="group" aria-label="<?= h($T['ui']['tempo']) ?>">
                        <button class="pj-nappi" type="button" data-tahti="-1" aria-label="<?= h($T['ui']['shorter']) ?>">&minus;</button>
                        <span class="pj-tahti__arvo"><span class="pj-tahti__otsikko"><?= h($T['ui']['tempo']) ?></span> <output class="pj-tahti__s"></output></span>
                        <button class="pj-nappi" type="button" data-tahti="1" aria-label="<?= h($T['ui']['longer']) ?>">+</button>
                    </div>
                    <label class="pj-pidatykset"<?= $valittu['pidatykset'] === null ? ' hidden' : '' ?>>
                        <input type="checkbox" class="pj-pidatykset__k"<?= $valittu['pidatykset'] ? ' checked' : '' ?>>
                        <span class="pj-kytkin" aria-hidden="true"></span> <?= h($T['ui']['holds']) ?>
                    </label>
                    <p class="pj-mittari"><span><?= h($T['ui']['round']) ?> <b class="pj-mittari__kierros">0</b></span> <span><?= h($T['ui']['elapsed']) ?> <b class="pj-mittari__aika">0:00</b></span></p>
                </div>

                <a class="pj-ohjeeseen" href="#ohje"><?= h($T['ui']['guide']) ?> <span aria-hidden="true">&#8964;</span></a>
            </div>
        </section>

        <!-- ===== Ohjeet: kaikki harjoitukset (ilman JS:ää kaikki näkyvissä; JS näyttää valitun) ===== -->
        <section class="pj-ohjeet" id="ohje" aria-label="<?= h($T['ui']['guide']) ?>">
            <?php foreach (PJ_TEKNIIKAT as $id => $tek): $t = $T['tek'][$id]; ?>
            <article class="pj-ohje" id="ohje-<?= h($id) ?>" data-tek="<?= h($id) ?>"<?= $id === $aktiivinen ? ' data-valittu' : '' ?>>
                <h2 class="pj-ohje__nimi"><span lang="sa-Latn"><?= h($tek['nimi']) ?></span> <small><?= h($t['tr']) ?></small></h2>
                <p class="pj-ohje__lead"><?= h($t['lead']) ?></p>
                <h3 class="pj-ohje__h"><?= h($T['ohje_h']) ?></h3>
                <ol class="pj-askeleet">
                    <?php foreach ($t['ohje'] as $askel): ?>
                    <li><?= h($askel) ?></li>
                    <?php endforeach; ?>
                </ol>
                <dl class="pj-tiedot">
                    <div><dt><?= h($T['vaikutus']) ?></dt><dd><?= h($t['vaikutus']) ?></dd></div>
                    <div><dt><?= h($T['huom']) ?></dt><dd><?= h($t['huom']) ?></dd></div>
                </dl>
            </article>
            <?php endforeach; ?>
            <p class="pj-turva"><?= h($T['safety']) ?></p>
        </section>
    </main>

    <?= alatunniste($lang, 'tumma', 'pj-ala',
        '<p class="pj-ala__kuva">' . h($T['kuva']) . '</p>'
      . '<a class="pj-ala__linkki" href="' . h($joogaUrl) . '"><span aria-hidden="true">&larr;</span> ' . h($T['joga']) . '</a>') ?>

</body>
</html>
