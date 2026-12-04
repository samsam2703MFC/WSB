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

const AGENCI_HUMEURS_WYNIK = [1 => 'wszystkie cele osiągnięte', 2 => 'większość celów osiągnięta', 3 => 'połowa celów osiągnięta', 4 => 'niewiele celów osiągniętych', 5 => 'cele nieosiągnięte'];
const AGENCI_HUMEURS = [1 => 'Troop w świetnej formie', 2 => 'Troop spokojny', 3 => 'Troop zaczyna oszczędzać', 4 => 'Troop na rezerwie', 5 => 'Troop wyczerpany'];

/** Le poste $posteId, seulement s'il appartient à l'entreprise $firmaId (sinon null : la page répond 404). */
function agenci_poste_de_firmy(PDO $pdo, int $firmaId, int $posteId): ?array {
    if ($firmaId <= 0 || $posteId <= 0) return null;
    $p = wsm_ai_poste($pdo, $firmaId, $posteId);
    return ($p && $p['agent']) ? $p : null;
}

/**
 * Le POST des réglages fins, commun à la fiche agent (niveau agent) et à la page du poste (niveau poste).
 * Appelé APRÈS console_csrf_ok(). `przywroc=<cle>` remet l'héritage ; sinon `reglage[<cle>]` : une valeur vide
 * remet aussi l'héritage. Tout est validé avant d'écrire : une erreur n'écrit rien.
 * @return array{0:bool,1:string} [ok, message]
 */
function agenci_reglages_post(PDO $pdo, array $post, bool $isAdmin, string $niveau, string $cible, string $kto): array {
    if (!$isAdmin) return [false, 'Tylko podgląd, brak uprawnień do zmian.'];
    // Un réglage d'agent ne s'écrit que pour un agent du catalogue.
    if ($niveau === 'agent' && wsm_ai_agent($pdo, $cible) === null) return [false, 'Nie ma takiego agenta.'];
    if (isset($post['przywroc'])) {
        return wsm_ai_reglage_ecrire($pdo, $niveau, $cible, (string) $post['przywroc'], null, $kto);
    }
    $champs = [];
    foreach ((array) ($post['reglage'] ?? []) as $cle => $valeur) {
        $cle = (string) $cle;
        if (!isset(WSM_AI_REGLAGES[$cle]) || !in_array($niveau, WSM_AI_REGLAGES[$cle]['niveaux'], true)) continue;
        $valeur = is_scalar($valeur) ? trim((string) $valeur) : '';
        if ($valeur !== '') {
            [$ok, $v] = wsm_ai_reglage_valider($cle, $valeur);
            if (!$ok) return [false, $v];
        }
        $champs[$cle] = $valeur;
    }
    if (!$champs) return [false, 'Brak zmian.'];
    $msgs = [];
    foreach ($champs as $cle => $valeur) {
        // Un champ resté vide alors que rien n'était posé à ce niveau : pas d'écriture, pas de journal.
        if ($valeur === '') {
            $deja = $pdo->prepare("SELECT COUNT(*) FROM wsm_ai_reglages WHERE niveau = ? AND cible = ? AND cle = ?");
            $deja->execute([$niveau, $cible, $cle]);
            if ((int) $deja->fetchColumn() === 0) continue;
        }
        [$ok, $m] = wsm_ai_reglage_ecrire($pdo, $niveau, $cible, $cle, $valeur, $kto);
        if (!$ok) return [false, $m];
        $msgs[] = $m;
    }
    return [true, $msgs ? implode(' ', $msgs) : 'Bez zmian.'];
}

/**
 * Une ligne du tableau des réglages : nom, valeur effective, source, champ, boutons.
 * $ukryte : champs cachés du formulaire (`kod`, ou `firma` et `poste`) ; `niveau` (agent ou poste) y figure aussi.
 * Le bouton « Przywróć dziedziczenie » n'apparaît que si la valeur vient du niveau courant.
 */
function agenci_reglage_ligne(string $cle, array $def, array $eff, bool $isAdmin, array $ukryte, ?array $efektywne = null): string {
    // $efektywne (valeur, note) : la valeur réellement appliquée quand elle diffère de la ligne stockée ; la source reste celle de $eff.
    $niveau = (string) ($ukryte['niveau'] ?? 'agent');
    $ici = $eff['source'] === ($niveau === 'poste' ? 'stanowisko' : 'katalog');
    $classe = $eff['source'] === 'stanowisko' ? 'ok' : ($eff['source'] === 'katalog' ? 'warn' : '');
    $valeur = $eff['valeur'] === null ? '' : (string) $eff['valeur'];
    $note = '';
    if ($efektywne !== null && !$ici) {
        $valeur = (string) ($efektywne['valeur'] ?? $valeur);
        $note = (string) ($efektywne['note'] ?? '');
    }
    if ($efektywne !== null && isset($efektywne['source'])) { $eff['source'] = (string) $efektywne['source']; $classe = ''; }
    $form = '<form method="post" class="row-form">' . console_csrf_field();
    foreach ($ukryte as $n => $v) $form .= '<input type="hidden" name="' . h((string) $n) . '" value="' . h((string) $v) . '">';
    $form .= '<input type="text" name="reglage[' . h($cle) . ']" value="' . h($ici ? $valeur : '') . '" placeholder="'
          . h($ici ? '' : ($valeur !== '' ? $valeur : 'brak')) . '"' . ($isAdmin ? '' : ' readonly') . '>';
    if ($isAdmin) {
        $form .= '<button type="submit">Zapisz</button>';
        if ($ici) $form .= '<button type="submit" name="przywroc" value="' . h($cle) . '" class="ghost">Przywróć dziedziczenie</button>';
    }
    $form .= '</form>';
    $aide = isset($def['aide']) ? '<br><small class="muted">' . h((string) $def['aide']) . '</small>' : '';
    return '<tr><td data-l="Ustawienie">' . h((string) $def['nom']) . $aide . '</td>'
         . '<td data-l="Wartość" class="mono">' . h($valeur !== '' ? $valeur : '-')
         . ($note !== '' ? ' <small class="muted">(' . h($note) . ')</small>' : '') . '</td>'
         . '<td data-l="Źródło">' . agenci_st($eff['source'], $classe) . '</td>'
         . '<td data-l="Zmiana">' . $form . '</td></tr>';
}

/**
 * La valeur EFFECTIVE du limite de crédits, pour les lignes qui n'ont pas de réglage à leur propre niveau (sinon la console
 * afficherait « brak » alors qu'un plafond s'applique). Niveau agent : le chiffre du catalogue ($agent). Niveau poste : le
 * plafond réel, et pour un essai sous un réglage d'agent (qui ne s'applique pas à l'essai) le crédit du poste avec une note.
 * @return array<string,array{valeur:string,source?:string,note?:string}> à passer à agenci_reglages_tableau
 */
function agenci_credits_efektywne(PDO $pdo, string $niveau, string $agentKod, ?array $poste, ?array $agent): array {
    if ($niveau === 'agent') {
        $r = wsm_ai_reglage($pdo, 'credits_mois', $agentKod, 0);
        return $r['source'] === 'domyślne' && $agent ? ['credits_mois' => ['valeur' => (string) (int) $agent['credits_mois'], 'source' => 'domyślne']] : [];
    }
    if (!$poste) return [];
    $r = wsm_ai_reglage($pdo, 'credits_mois', $agentKod, (int) $poste['id']);
    if ($r['source'] === 'domyślne') return ['credits_mois' => ['valeur' => (string) wsm_ai_plafond($pdo, $poste), 'source' => 'domyślne']];
    if ($r['source'] === 'katalog' && ($poste['origine'] ?? '') !== 'abonnement') {
        return ['credits_mois' => ['valeur' => (string) (int) $poste['credits_mois'], 'note' => 'nie dotyczy okresu próbnego']];
    }
    return [];
}

/** Le tableau des réglages d'un niveau ('agent' ou 'poste'). */
function agenci_reglages_tableau(PDO $pdo, string $niveau, string $agentKod, int $posteId, bool $isAdmin, array $ukryte, array $efektywne = []): string {
    $ukryte['niveau'] = $niveau;
    $o = '<div class="tablewrap"><table class="rwd"><thead><tr><th>Ustawienie</th><th>Wartość</th><th>Źródło</th><th>Zmiana</th></tr></thead><tbody>';
    $entete = false;
    foreach (WSM_AI_REGLAGES as $cle => $def) {
        if (!in_array($niveau, $def['niveaux'], true)) continue;
        if (!$entete && str_starts_with($cle, 'cible.')) {   // les cibles de résultat, sous leur propre intertitre
            $o .= '<tr><th colspan="4" class="muted">Cele wyników</th></tr>';
            $entete = true;
        }
        $o .= agenci_reglage_ligne($cle, $def, wsm_ai_reglage($pdo, $cle, $agentKod, $posteId), $isAdmin, $ukryte, $efektywne[$cle] ?? null);
    }
    return $o . '</tbody></table></div>';
}

/** Le panneau « Wyniki » d'un poste (console seulement) : indicateurs, cibles, atteint ou non, humeur de résultat. */
function agenci_wyniki_panneau(PDO $pdo, array $firma, array $poste): string {
    $r = wsm_ai_resultats($pdo, $firma, $poste);
    $o = '<p class="hint">Obliczane z zadań okresu budżetu, które się liczą (bez testów). Pusty cel to wskaźnik bez oceny.</p>'
       . '<p>Zadania, które się liczą: <b>' . (int) $r['comptees'] . '</b></p>';
    if ($r['humeur'] !== null) {
        $o .= '<p>Nastrój wyniku: <b>W' . (int) $r['humeur'] . '</b>, ' . h(AGENCI_HUMEURS_WYNIK[(int) $r['humeur']] ?? '') . '</p>';
    } else {
        $o .= '<p>Nastrój wyniku: <b>-</b> <small class="muted">(' . h($r['raison']) . ')</small></p>';
    }
    $o .= '<div class="tablewrap"><table class="rwd"><thead><tr><th>Wskaźnik</th><th>Wartość</th><th>Cel</th><th>Źródło celu</th><th>Osiągnięty</th></tr></thead><tbody>';
    foreach ($r['indicateurs'] as $cle => $i) {
        $def = WSM_AI_INDICATEURS[$cle];
        $u = $def['unite'] !== '' ? ' ' . $def['unite'] : '';
        $fmt = fn(?float $x): string => $x === null ? '-' : rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.') . $u;
        $sens = $def['sens'] === 'min' ? 'min. ' : 'maks. ';
        $at = $i['atteint'] === null ? agenci_st('-') : ($i['atteint'] ? agenci_st('tak', 'ok') : agenci_st('nie', 'warn'));
        $o .= '<tr><td data-l="Wskaźnik">' . h($def['nom']) . '</td><td data-l="Wartość" class="mono">' . h($fmt($i['valeur'])) . '</td>'
            . '<td data-l="Cel" class="mono">' . ($i['cible'] === null ? '-' : h($sens . $fmt($i['cible']))) . '</td>'
            . '<td data-l="Źródło celu">' . agenci_st($i['source']) . '</td><td data-l="Osiągnięty">' . $at . '</td></tr>';
    }
    return $o . '</tbody></table></div>';
}
