<?php
// ============================================================================
//  agenci_wspolne.php, ce que partagent les écrans « Agenci AI » de la
//  console (agenci, firmy, zuzycie, modele). Pas un écran : inclus seulement.
// ============================================================================
declare(strict_types=1);

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

const AGENCI_ETATY = [
    'en_attente' => 'Próba nierozpoczęta', 'essai' => 'Okres próbny', 'essai_expire' => 'Próba zakończona',
    'abonne' => 'Abonament aktywny', 'abonnement_expire' => 'Abonament wygasł', 'suspendu' => 'Zawieszona',
];
const AGENCI_DANE = [
    'conservees' => 'Zachowane', 'suppression_programmee' => 'Usunięcie zaplanowane',
    'suppression_en_cours' => 'Usuwanie w toku', 'supprimees' => 'Usunięte',
];
const AGENCI_ROLE = ['proprietaire' => 'Właściciel', 'admin' => 'Administrator', 'collaborateur' => 'Współpracownik'];

const AGENCI_CSS = <<<'CSS'
  .hint { color: var(--text-muted); font-size: 13.5px; margin: 0 0 18px; max-width: 86ch; line-height: 1.6; }
  .st { font-size: 12px; padding: 2px 8px; border-radius: 6px; border: 1px solid var(--border-subtle); white-space: nowrap; }
  .st.ok { color: var(--success, #1b7f4c); border-color: color-mix(in srgb, var(--success, #1b7f4c) 45%, transparent); }
  .st.warn { color: var(--warn, #9a6a00); border-color: color-mix(in srgb, var(--warn, #9a6a00) 45%, transparent); }
  .st.err { color: var(--danger, #b42318); border-color: color-mix(in srgb, var(--danger, #b42318) 45%, transparent); }
  .mono { font-family: var(--font-mono); font-size: 12.5px; }
  .row-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 8px 0; }
  .row-form button { white-space: nowrap; }
  .row-form input[type=text], .row-form input[type=number] { max-width: 260px; }
  details.box { border: 1px solid var(--border-subtle); border-radius: 10px; padding: 0 14px; margin: 8px 0; background: var(--surface-card); }
  details.box summary { cursor: pointer; font-weight: 600; padding: 12px 0; }
  details.box[open] { padding-bottom: 14px; }
  .klienci li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 6px 0; }
  .klienci li form { margin: 0 0 0 auto; }
  textarea.instr { width: 100%; min-height: 320px; font-family: var(--font-mono); font-size: 12.5px; line-height: 1.5; }
  .lien { word-break: break-all; font-family: var(--font-mono); font-size: 12.5px; background: var(--paper-soft, #f5f5f8); padding: 8px 10px; border-radius: 8px; }
  .kol2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
  .dziennik li { font-size: 13px; margin: 3px 0; }
  .dziennik time { color: var(--text-muted); font-family: var(--font-mono); font-size: 12px; margin-right: 6px; }
CSS;

/** Le module est-il allumé ? Sinon une page qui dit où l'allumer, et rien d'autre. */
function agenci_wymagaj(PDO $pdo, array $me, string $tytul): void {
    if (wsm_ai_wlaczone($pdo)) { wsm_ai_pret($pdo); return; }
    console_head($tytul, $me, AGENCI_CSS, '');
    console_crumbs(['Pulpit' => 'pulpit.php', $tytul => null]);
    echo '<div class="panel"><p>Moduł <b>Agenci AI</b> jest wyłączony dla tego sklepu. Włącz go w '
       . console_lien($me, 'funkcje.php', 'Funkcje sklepu') . '.</p></div>';
    console_foot();
    exit;
}

function agenci_st(string $tekst, string $klasa = ''): string {
    return '<span class="st' . ($klasa !== '' ? ' ' . h($klasa) : '') . '">' . h($tekst) . '</span>';
}

function agenci_etat(string $e): string {
    $k = ['abonne' => 'ok', 'essai' => 'ok', 'en_attente' => '', 'essai_expire' => 'warn', 'abonnement_expire' => 'warn', 'suspendu' => 'err'][$e] ?? '';
    return agenci_st(AGENCI_ETATY[$e] ?? $e, $k);
}

function agenci_usd(int $micro): string { return '$' . number_format($micro / 1e6, 2, ',', ' '); }
function agenci_zl(int $grosze): string { return number_format($grosze / 100, 2, ',', ' ') . ' zł'; }
function agenci_data(?string $d, bool $godz = false): string { return $d ? date($godz ? 'd.m.Y H:i' : 'd.m.Y', (int) strtotime($d)) : '-'; }
