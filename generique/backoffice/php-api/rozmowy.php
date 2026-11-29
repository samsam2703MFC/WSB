<?php
// ============================================================================
//  rozmowy.php — « Umów rozmowę » : le client demande qu'on le rappelle.
//
//  LA DEMANDE (PDG, 29/11/2026) : « un assistant Troop dans le coin haut à
//  droite, visible partout et tout le temps : prends rendez-vous avec nous ;
//  une fenêtre avec SMS, téléphone, mail ; on te rappelle au plus vite et on
//  t'envoie un SMS 5 minutes avant ».
//
//  LE CHEMIN :
//   1. Le client laisse son nom, la façon dont il veut être joint (téléphone,
//      SMS ou e-mail) et de quoi le joindre. Mêmes garde-fous que le contact,
//      par le même code : champ piège, jeton horodaté signé, plafond par IP —
//      compté AVEC les messages du contact, car c'est la même porte.
//   2. La demande entre dans la messagerie (Poczta), comme un courrier reçu,
//      et dans wsm_rozmowy. Le client reçoit un accusé : SMS s'il a donné un
//      numéro et que SMSAPI est configuré, sinon e-mail s'il en a donné un.
//   3. L'équipe fixe l'heure dans la console (Kontakty → Rozmowy) : « za 5
//      min », « za 30 min » ou une heure précise.
//   4. La tâche planifiée (kolejka.php) envoie le rappel 5 minutes avant :
//      un SMS ; sans numéro ou sans SMSAPI, un e-mail. Jamais la nuit (la
//      règle des SMS : 8 h – 21 h, heure de Varsovie), jamais plus de dix
//      minutes après l'heure prévue : un rappel en retard n'aide personne.
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const WSM_ROZMOWA_KANALY   = ['tel', 'sms', 'mail'];
const WSM_ROZMOWA_STATUSY  = ['nowa' => 'Nowa', 'zaplanowana' => 'Zaplanowana', 'zrobiona' => 'Zrobiona', 'anulowana' => 'Anulowana'];
/** Le rappel part tant de minutes avant l'appel. */
const WSM_ROZMOWA_PRZED_MIN = 5;
/** Au-delà de ce retard sur l'heure prévue, on n'envoie plus de rappel. */
const WSM_ROZMOWA_SPOZNIENIE_MIN = 10;

/**
 * Les SMS, dans la langue du client. {marka} : la boutique ; {godzina} :
 * l'heure de l'appel. Courts exprès : un SMS au-delà de 160 signes en coûte deux.
 */
const WSM_ROZMOWA_SMS = [
    'potwierdzenie' => [
        'pl' => '{marka}: dziękujemy! Oddzwonimy najszybciej, jak to możliwe. 5 minut przed rozmową dostaniesz SMS.',
        'en' => '{marka}: thank you! We will call you back as soon as possible and text you 5 minutes before.',
        'uk' => '{marka}: дякуємо! Ми передзвонимо якнайшвидше. За 5 хвилин до розмови надішлемо SMS.',
        'de' => '{marka}: danke! Wir rufen Sie so schnell wie möglich zurück und schicken 5 Minuten vorher eine SMS.',
        'fr' => '{marka} : merci ! Nous vous rappelons au plus vite et vous envoyons un SMS 5 minutes avant.',
        'nl' => '{marka}: bedankt! We bellen je zo snel mogelijk terug en sturen 5 minuten vooraf een sms.',
    ],
    'przypomnienie' => [
        'pl' => '{marka}: za 5 minut (ok. {godzina}) zadzwonimy do Ciebie. Do usłyszenia!',
        'en' => '{marka}: we will call you in 5 minutes (around {godzina}). Talk soon!',
        'uk' => '{marka}: за 5 хвилин (близько {godzina}) ми вам зателефонуємо. До зв’язку!',
        'de' => '{marka}: Wir rufen Sie in 5 Minuten an (gegen {godzina}). Bis gleich!',
        'fr' => '{marka} : nous vous appelons dans 5 minutes (vers {godzina}). À tout de suite !',
        'nl' => '{marka}: we bellen je over 5 minuten (rond {godzina}). Tot zo!',
    ],
];

function wsm_rozmowy_ensure(PDO $pdo): void {
    if (!wsm_table_exists($pdo, 'wsm_rozmowy')) wsm_apply_schema($pdo);
}

/**
 * L'HEURE DE VARSOVIE pour tout ce qu'on lit ou écrit : le SMS (« vers
 * 14:30 »), la console, l'heure saisie par l'équipe. Le PHP du serveur peut
 * être à l'heure UTC : sans cela, le client lirait une heure de moins.
 */
function wsm_rozmowa_fmt(int $ts, string $format): string {
    $d = new DateTime('@' . $ts);
    $d->setTimezone(new DateTimeZone('Europe/Warsaw'));
    return $d->format($format);
}

/** L'heure saisie dans la console (« 2026-11-30T14:30 », heure de Varsovie). */
function wsm_rozmowa_parse(string $local): ?int {
    $d = DateTime::createFromFormat('Y-m-d\TH:i', trim($local), new DateTimeZone('Europe/Warsaw'))
      ?: DateTime::createFromFormat('Y-m-d H:i', trim($local), new DateTimeZone('Europe/Warsaw'));
    return $d ? $d->getTimestamp() : null;
}

/** L'heure « maintenant », remplaçable dans les tests (la même horloge que les SMS). */
function wsm_rozmowa_teraz(): int {
    return function_exists('wsm_sms_teraz') ? wsm_sms_teraz() : time();
}

/** Un SMS de ce module, dans la langue du client, prêt à partir. */
function wsm_rozmowa_sms_tekst(string $rodzaj, string $lang, array $vars): string {
    $t = WSM_ROZMOWA_SMS[$rodzaj][$lang] ?? WSM_ROZMOWA_SMS[$rodzaj]['pl'];
    $t = strtr($t, ['{marka}' => (string) ($vars['marka'] ?? ''), '{godzina}' => (string) ($vars['godzina'] ?? '')]);
    // Sans diacritiques quand l'alphabet latin le permet : un SMS reste en un
    // seul morceau (160 signes au lieu de 70). L'ukrainien garde son alphabet.
    if ($lang !== 'uk' && function_exists('wsm_sms_ascii')) $t = wsm_sms_ascii($t);
    return $t;
}

/**
 * Le client demande qu'on le rappelle.
 * @return array{0:int, 1:array<string,string>} [id, erreurs] — les clés
 *         d'erreur (name, phone, email, consent, _limit, _bot, _db) sont
 *         traduites par la boutique ; les valeurs sont pour le journal.
 */
function wsm_rozmowa_submit(PDO $pdo, array $in, string $lang = 'pl'): array {
    require_once __DIR__ . '/contact.php';
    require_once __DIR__ . '/mail.php';
    wsm_rozmowy_ensure($pdo);

    if (trim((string) ($in['firma_www'] ?? '')) !== '') return [0, ['_bot' => 'piege']];
    [$okStamp, $pourquoi] = wsm_contact_stamp_ok((string) ($in['_ts'] ?? ''));
    if (!$okStamp) return [0, ['_bot' => $pourquoi]];
    $ip = wsm_contact_ip();
    if (wsm_contact_trop($pdo, $ip)) return [0, ['_limit' => 'zbyt wiele próśb z tego adresu']];

    $e = [];
    $imie = trim((string) ($in['name'] ?? ''));
    if ($imie === '' || mb_strlen($imie) > 120) $e['name'] = 'imię wymagane (maks. 120 znaków)';

    $kanal = (string) ($in['kanal'] ?? 'tel');
    if (!in_array($kanal, WSM_ROZMOWA_KANALY, true)) $kanal = 'tel';

    $tel = trim((string) ($in['phone'] ?? ''));
    if ($tel !== '' && !preg_match('/^[0-9 +()\-]{6,24}$/', $tel)) $e['phone'] = 'nieprawidłowy numer';
    elseif ($tel === '' && $kanal !== 'mail') $e['phone'] = 'numer wymagany';

    $mail = strtolower(trim((string) ($in['email'] ?? '')));
    if ($mail !== '' && (!filter_var($mail, FILTER_VALIDATE_EMAIL) || mb_strlen($mail) > 190)) $e['email'] = 'nieprawidłowy adres';
    elseif ($mail === '' && $kanal === 'mail') $e['email'] = 'adres wymagany';

    $temat = trim(mb_substr((string) ($in['temat'] ?? ''), 0, 600));
    if (empty($in['consent'])) $e['consent'] = 'zgoda wymagana';
    if ($e) return [0, $e];

    $kanalPl = ['tel' => 'telefon', 'sms' => 'SMS', 'mail' => 'e-mail'][$kanal];
    $tresc = "Umów rozmowę · kontakt: $kanalPl · język: $lang"
           . ($tel !== '' ? "\nTelefon: $tel" : '') . ($mail !== '' ? "\nE-mail: $mail" : '')
           . "\n\n" . ($temat !== '' ? $temat : '(bez tematu)')
           . "\n\nUstal godzinę w Kontakty → Rozmowy: 5 minut wcześniej klient dostanie przypomnienie.";
    // `actor` porte l'IP : c'est ce qui fait compter la demande dans le
    // plafond du formulaire de contact (wsm_contact_trop).
    $mid = wsm_mail_queue($pdo, [
        'email' => $mail, 'direction' => 'wejscie',
        'subject' => 'Umów rozmowę — ' . $imie . ' (' . $kanalPl . ')',
        'body' => $tresc, 'actor' => 'formularz|' . $ip,
    ]);
    try {
        $now = date('Y-m-d H:i:s', wsm_rozmowa_teraz());
        $pdo->prepare("INSERT INTO wsm_rozmowy (imie, kanal, telefon, email, temat, lang, status, message_id, zgoda_tekst, ip, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,'nowa',?,?,?,?,?)")
            ->execute([$imie, $kanal, $tel, $mail, $temat, $lang, $mid, mb_substr((string) ($in['_zgoda'] ?? ''), 0, 600), $ip, $now, $now]);
        $id = (int) $pdo->lastInsertId();
    } catch (Throwable $ex) {
        return [0, ['_db' => 'zapis: ' . $ex->getMessage()]];
    }
    wsm_rozmowa_powiadom($pdo, $id, 'potwierdzenie');
    return [$id, []];
}

/** Une demande. */
function wsm_rozmowa_get(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare("SELECT * FROM wsm_rozmowy WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

/**
 * Prévient le client — l'accusé (« potwierdzenie ») ou le rappel 5 minutes
 * avant (« przypomnienie »). Un SMS s'il a un numéro et que SMSAPI est
 * configuré, à une heure décente ; sinon un e-mail s'il a une adresse.
 * Silencieux à la moindre panne : la demande est DÉJÀ enregistrée.
 * @return string ce qui est parti : 'sms', 'mail', ou '' (rien), ou 'czekaj'
 *         (SMSAPI en panne passagère : on réessaiera à la minute suivante).
 */
function wsm_rozmowa_powiadom(PDO $pdo, int $id, string $rodzaj): string {
    $r = wsm_rozmowa_get($pdo, $id);
    if (!$r) return '';
    $lang = (string) $r['lang'];
    $marka = function_exists('wsm_brand_name') ? wsm_brand_name() : '';
    $godzina = $r['termin'] ? wsm_rozmowa_fmt((int) strtotime((string) $r['termin']), 'H:i') : '';
    try {
        require_once __DIR__ . '/smsapi.php';
        if ((string) $r['telefon'] !== '' && wsm_sms_enabled() && wsm_sms_godziny_ok(wsm_rozmowa_teraz())) {
            $res = wsm_sms_send_raw((string) $r['telefon'], wsm_rozmowa_sms_tekst($rodzaj, $lang, ['marka' => $marka, 'godzina' => $godzina]),
                                    false, 'rozmowa-' . $id . '-' . $rodzaj . '-' . substr(md5((string) $r['termin']), 0, 6));
            if ($res['ok']) return 'sms';
            if ($res['panne'] && $rodzaj === 'przypomnienie') return 'czekaj';
        }
    } catch (Throwable $e) { /* on passe à l'e-mail */ }
    if ((string) $r['email'] === '') return '';
    try {
        require_once __DIR__ . '/mail.php';
        $event = $rodzaj === 'potwierdzenie' ? 'rozmowa' : 'rozmowa_przypomnienie';
        $tpl = wsm_mail_template_for_event($pdo, $event, $lang) ?: wsm_mail_template_for_event($pdo, $event, 'pl');
        if (!$tpl) return '';
        $vars = ['imie' => (string) $r['imie'], 'godzina' => $godzina, 'sklep' => wsm_mail_shop_url()];
        $mid = wsm_mail_queue($pdo, [
            'email' => (string) $r['email'], 'direction' => 'wyjscie',
            'subject' => wsm_mail_render((string) $tpl['subject'], $vars),
            'body' => wsm_mail_render((string) $tpl['body'], $vars),
            'template_code' => (string) $tpl['code'],
            'event_key' => $event . ':' . $id . ':' . (string) ($r['termin'] ?? ''),
            'actor' => 'rozmowa',
        ]);
        if ($mid > 0 && wsm_mail_enabled()) wsm_mail_send($pdo, $mid);
        return $mid > 0 ? 'mail' : '';
    } catch (Throwable $e) { return ''; }
}

/**
 * Les demandes, pour la console : les nouvelles d'abord (la plus ancienne en
 * tête — elle attend depuis le plus longtemps), puis les appels prévus dans
 * l'ordre de l'heure, puis les trente dernières closes.
 * @return array{nowe:array, zaplanowane:array, zamkniete:array}
 */
function wsm_rozmowy_lista(PDO $pdo): array {
    wsm_rozmowy_ensure($pdo);
    $q = fn(string $sql) => $pdo->query($sql)->fetchAll() ?: [];
    return [
        'nowe'        => $q("SELECT * FROM wsm_rozmowy WHERE status = 'nowa' ORDER BY created_at, id"),
        'zaplanowane' => $q("SELECT * FROM wsm_rozmowy WHERE status = 'zaplanowana' ORDER BY termin, id"),
        'zamkniete'   => $q("SELECT * FROM wsm_rozmowy WHERE status IN ('zrobiona','anulowana') ORDER BY updated_at DESC, id DESC LIMIT 30"),
    ];
}

/**
 * L'équipe fixe l'heure de l'appel. Une heure déjà passée de plus de deux
 * minutes est refusée : on ne promet pas un appel dans le passé.
 * @return array{0:bool, 1:string}
 */
function wsm_rozmowa_zaplanuj(PDO $pdo, int $id, int $ts, string $actor): array {
    $r = wsm_rozmowa_get($pdo, $id);
    if (!$r) return [false, 'Nie ma takiej prośby.'];
    if ($ts < wsm_rozmowa_teraz() - 120) return [false, 'Ta godzina już minęła.'];
    $pdo->prepare("UPDATE wsm_rozmowy SET status = 'zaplanowana', termin = ?, przypomnienie = '', przypomnienie_at = NULL,
                   updated_at = ?, updated_by = ? WHERE id = ?")
        ->execute([date('Y-m-d H:i:s', $ts), date('Y-m-d H:i:s', wsm_rozmowa_teraz()), mb_substr($actor, 0, 120), $id]);
    return [true, 'Rozmowa z ' . $r['imie'] . ' o ' . wsm_rozmowa_fmt($ts, 'H:i') . (wsm_rozmowa_fmt($ts, 'Y-m-d') !== wsm_rozmowa_fmt(wsm_rozmowa_teraz(), 'Y-m-d') ? ' (' . wsm_rozmowa_fmt($ts, 'd.m') . ')' : '')
                  . ' — przypomnienie pójdzie ' . WSM_ROZMOWA_PRZED_MIN . ' min wcześniej.'];
}

/** Zrobiona, anulowana, ou de nouveau « nowa ». */
function wsm_rozmowa_status(PDO $pdo, int $id, string $status, string $actor): array {
    if (!isset(WSM_ROZMOWA_STATUSY[$status]) || $status === 'zaplanowana') return [false, 'Nieznany status.'];
    $r = wsm_rozmowa_get($pdo, $id);
    if (!$r) return [false, 'Nie ma takiej prośby.'];
    $pdo->prepare("UPDATE wsm_rozmowy SET status = ?, updated_at = ?, updated_by = ? WHERE id = ?")
        ->execute([$status, date('Y-m-d H:i:s', wsm_rozmowa_teraz()), mb_substr($actor, 0, 120), $id]);
    return [true, $r['imie'] . ' — ' . WSM_ROZMOWA_STATUSY[$status] . '.'];
}

/**
 * La pompe, à chaque passage de la tâche planifiée : le rappel des appels qui
 * commencent dans 5 minutes ou moins. Un appel en retard de plus de dix
 * minutes n'a plus de rappel ; une panne passagère de SMSAPI réessaie.
 * @return int nombre de rappels partis
 */
function wsm_rozmowy_pompa(PDO $pdo): int {
    if (!wsm_table_exists($pdo, 'wsm_rozmowy')) return 0;
    $now = wsm_rozmowa_teraz();
    $st = $pdo->prepare("SELECT id, termin FROM wsm_rozmowy WHERE status = 'zaplanowana' AND przypomnienie_at IS NULL
                         AND termin IS NOT NULL AND termin <= ? ORDER BY termin LIMIT 20");
    $st->execute([date('Y-m-d H:i:s', $now + WSM_ROZMOWA_PRZED_MIN * 60)]);
    $up = $pdo->prepare("UPDATE wsm_rozmowy SET przypomnienie = ?, przypomnienie_at = ? WHERE id = ?");
    $n = 0;
    foreach ($st->fetchAll() ?: [] as $r) {
        $t = (int) strtotime((string) $r['termin']);
        if ($t < $now - WSM_ROZMOWA_SPOZNIENIE_MIN * 60) {
            $up->execute(['pominięte: za późno', date('Y-m-d H:i:s', $now), (int) $r['id']]);
            continue;
        }
        $co = wsm_rozmowa_powiadom($pdo, (int) $r['id'], 'przypomnienie');
        if ($co === 'czekaj') continue;
        $up->execute([$co !== '' ? $co : 'pominięte: brak kanału', date('Y-m-d H:i:s', $now), (int) $r['id']]);
        if ($co !== '') $n++;
    }
    return $n;
}
