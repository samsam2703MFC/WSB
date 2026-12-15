<?php
declare(strict_types=1);

// Deux destinataires, sans réseau ni modification de la boutique configurée.
putenv('WSM_CONFIG_FILE');
putenv('WSM_DB_ENGINE=sqlite');
putenv('WSM_SQLITE_PATH=:memory:');
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/delivery.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/contact.php';
require_once dirname(__DIR__) . '/mail.php';
$pdo = wsm_bootstrap();
wsm_config_overlay(['mail' => ['transport' => 'mail', 'from' => 'sender@example.org', 'reply_to' => 'service@example.org']]);
$contact = $pdo->prepare("UPDATE wsm_shop_i18n SET v = ? WHERE lang = 'pl' AND k = 'footer.email'");
$contact->execute(['shop@example.org']);
$sent = [];
$offline = true;
wsm_mail_transport(function (array $mail) use (&$sent, &$offline) {
    $sent[] = $mail;
    return $offline && $mail['to'] === 'shop@example.org' ? [false, 'SMTP test'] : [true, ''];
});
function check_contact(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
    echo "OK $test\n";
}
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$form = [
    'name' => 'Jan Kowalski', 'phone' => '+48 600 100 200', 'email' => 'jan@example.org',
    'message' => 'Czy produkt jest dostępny?', 'topic' => 'pytanie', 'consent' => '1',
    '_ts' => wsm_contact_stamp(time() - 10), 'to' => 'other@example.org',
];
[$id] = wsm_contact_submit($pdo, $form, 'en');
check_contact($id > 0 && count($sent) === 2, 'deux envois indépendants');
$shop = $sent[0];
check_contact($shop['to'] === 'shop@example.org' && str_contains($shop['subject'], 'Pytanie'), 'contact de la boutique');
foreach (['email', 'name', 'phone', 'message'] as $field) {
    check_contact(str_contains($shop['body'], $form[$field]), $field);
}
$headers = wsm_mail_headers($shop);
check_contact($headers['Reply-To'] === $form['email'] && str_contains($headers['From'], 'sender@example.org'), 'répondre au visiteur');
check_contact($sent[1]['to'] === $form['email'] && wsm_mail_headers($sent[1])['Reply-To'] === 'service@example.org'
    && str_contains($sent[1]['subject'], 'received'), 'accusé anglais malgré la panne');
$lookup = $pdo->prepare('SELECT id, status FROM wsm_messages WHERE event_key = ?');
$lookup->execute(['formularz-sklep:' . $id]);
$notification = $lookup->fetch();
check_contact($notification['status'] === 'blad', 'échec visible dans Poczta');
$offline = false;
wsm_contact_notifier_boutique($pdo, $id);
check_contact(count($sent) === 2, 'pas de doublon');
[$ok] = wsm_mail_send($pdo, (int) $notification['id']);
check_contact($ok && count($sent) === 3 && $sent[2]['to'] === $shop['to']
    && wsm_mail_headers($sent[2])['Reply-To'] === $form['email'], 'renvoi de la copie seule');
$contact->execute(['adresse invalide']);
[$second] = wsm_contact_submit($pdo, $form);
check_contact($second > 0 && count($sent) === 4 && $sent[3]['to'] === $form['email'], 'aucune copie à une adresse invalide');
$contact->execute(['shop@example.org']);
wsm_config_overlay(['mail' => ['from' => '']]);
[$third] = wsm_contact_submit($pdo, $form);
$lookup->execute(['formularz-sklep:' . $third]);
check_contact($lookup->fetch()['status'] === 'kolejka' && count($sent) === 4, 'en attente sans SMTP');
