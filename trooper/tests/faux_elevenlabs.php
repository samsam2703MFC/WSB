<?php
// Un faux ElevenLabs pour les tests : les voix du compte, et une phrase « dite » (un vrai WAV court + le minutage).
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (($_SERVER['HTTP_XI_API_KEY'] ?? '') !== 'el-test-cle-factice-123456') { http_response_code(401); echo json_encode(['detail' => ['message' => 'invalid api key']]); exit; }
if ($uri === '/v1/voices') { echo json_encode(['voices' => [['voice_id' => 'VoixTroop0001', 'name' => 'Troop Street', 'category' => 'generated', 'labels' => ['gender' => 'male', 'accent' => 'french']]]]); exit; }
if (preg_match('~^/v1/text-to-speech/([A-Za-z0-9]+)/with-timestamps$~', $uri)) {
    $b = json_decode(file_get_contents('php://input'), true);
    file_put_contents(getenv('FAUX_EL_JOURNAL') ?: sys_get_temp_dir() . '/faux_el.jsonl', json_encode(['voix' => basename(dirname($uri)), 'corps' => $b, 'format' => $_GET['output_format'] ?? '']) . "\n", FILE_APPEND);
    $n = 8000; $d = ''; for ($i = 0; $i < $n; $i++) $d .= pack('v', (int) (8000 * sin(2 * M_PI * 220 * $i / 16000)));
    $wav = 'RIFF' . pack('V', 36 + strlen($d)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16) . 'data' . pack('V', strlen($d)) . $d;
    $t = (string) $b['text']; $c = mb_str_split($t); $k = count($c);
    echo json_encode(['audio_base64' => base64_encode($wav), 'alignment' => ['characters' => $c,
        'character_start_times_seconds' => array_map(fn($i) => round($i * 0.5 / max(1, $k), 3), range(0, $k - 1)),
        'character_end_times_seconds' => array_map(fn($i) => round(($i + 1) * 0.5 / max(1, $k), 3), range(0, $k - 1))]]);
    exit;
}
if ($uri === '/v1/speech-to-text') {
    $f = $_FILES['file'] ?? null;
    file_put_contents((getenv('FAUX_EL_JOURNAL') ?: sys_get_temp_dir() . '/faux_el.jsonl') . '.stt', json_encode(['post' => $_POST, 'nom' => $f['name'] ?? '', 'type' => $f['type'] ?? '', 'taille' => $f['size'] ?? 0]) . "\n", FILE_APPEND);
    if (!$f || ($f['size'] ?? 0) < 1000) { http_response_code(422); echo json_encode(['detail' => ['message' => 'fichier absent']]); exit; }
    // Comme Scribe : chaque mot et son minutage (le dernier finit à 2,4 s ; src/conso.php compte les secondes écoutées).
    echo json_encode(['language_code' => 'fra', 'text' => 'Donne-moi les chiffres de Halle.', 'words' => [
        ['text' => 'Donne-moi', 'start' => 0.2, 'end' => 0.8, 'type' => 'word'], ['text' => 'les', 'start' => 0.9, 'end' => 1.1, 'type' => 'word'],
        ['text' => 'chiffres', 'start' => 1.2, 'end' => 1.7, 'type' => 'word'], ['text' => 'de', 'start' => 1.8, 'end' => 1.9, 'type' => 'word'],
        ['text' => 'Halle.', 'start' => 2.0, 'end' => 2.4, 'type' => 'word']]]);
    exit;
}
http_response_code(404); echo '{}';
