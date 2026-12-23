<?php
declare(strict_types=1);

const CONSULTAS = [
    'spc-maxi' => [
        'produto' => '325',
        'funcionalidades' => [
            'cpf' => '97109',
            'cnpj' => '102910',
        ],
    ],
];

const TIPOS_PESSOA = [
    'cpf' => 'F',
    'cnpj' => 'J',
];

const STATUS_POR_CODIGO = [
    'operador_horario_nao_permitido' => 503,
    'operador_bloqueado' => 503,
    'credenciais_invalidas' => 502,
    'configuracao_ausente' => 500,
];

require_once __DIR__ . '/resultado.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
set_time_limit(100);

function reply(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function carregarEnv(string $arquivo): void
{
    if (!is_readable($arquivo)) {
        return;
    }
    $linhas = file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha === '' || $linha[0] === '#' || strpos($linha, '=') === false) {
            continue;
        }
        [$nome, $valor] = explode('=', $linha, 2);
        $nome = trim($nome);
        $valor = trim($valor);
        if ((string) getenv($nome) === '') {
            putenv($nome . '=' . $valor);
        }
    }
}

function digitoVerificador(string $base, array $pesos): int
{
    $soma = 0;
    foreach ($pesos as $i => $peso) {
        $soma += (ord($base[$i]) - 48) * $peso;
    }
    $resto = $soma % 11;
    return $resto < 2 ? 0 : 11 - $resto;
}

function cpfValido(string $documento): bool
{
    if (preg_match('/^(\d)\1{10}$/D', $documento)) {
        return false;
    }
    $d1 = digitoVerificador($documento, [10, 9, 8, 7, 6, 5, 4, 3, 2]);
    $d2 = digitoVerificador(substr($documento, 0, 9) . $d1, [11, 10, 9, 8, 7, 6, 5, 4, 3, 2]);
    return $documento[9] === (string) $d1 && $documento[10] === (string) $d2;
}

function cnpjValido(string $documento): bool
{
    if (preg_match('/^(.)\1{13}$/D', $documento)) {
        return false;
    }
    $d1 = digitoVerificador($documento, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    $d2 = digitoVerificador(substr($documento, 0, 12) . $d1, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    return $documento[12] === (string) $d1 && $documento[13] === (string) $d2;
}

function normalizarDocumento(string $documento): string
{
    return strtoupper(preg_replace('/[.\/\-\s]/', '', $documento));
}

carregarEnv(__DIR__ . '/.env');

$apiKey = getenv('API_KEY');
if (getenv('REQUIRE_API_KEY') === '1' && (!$apiKey || strlen($apiKey) < 32)) {
    reply(503, ['status' => 'erro', 'mensagem' => 'API_KEY não configurada ou menor que 32 caracteres.']);
}
if ($apiKey && !hash_equals($apiKey, $_SERVER['HTTP_X_API_KEY'] ?? '')) {
    reply(401, ['status' => 'erro', 'mensagem' => 'Chave de acesso inválida ou ausente.']);
}

$caminho = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$partes = $caminho === '' ? [] : explode('/', $caminho);
if (count($partes) !== 1 || !isset(CONSULTAS[$partes[0]])) {
    reply(404, [
        'status' => 'erro',
        'mensagem' => 'Rota não encontrada. Use POST /{consulta} com o campo documento.',
        'consultas' => array_keys(CONSULTAS),
    ]);
}
$nomeConsulta = $partes[0];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    reply(405, ['status' => 'erro', 'mensagem' => 'Use POST com um objeto JSON.']);
}
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    reply(415, ['status' => 'erro', 'mensagem' => 'Envie Content-Type: application/json.']);
}
$raw = file_get_contents('php://input', false, null, 0, 4097);
if ($raw === false || strlen($raw) > 4096) {
    reply(413, ['status' => 'erro', 'mensagem' => 'Corpo da requisição muito grande.']);
}
$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['documento']) || !is_string($data['documento']) || trim($data['documento']) === '') {
    reply(400, [
        'status' => 'erro',
        'mensagem' => 'Envie um objeto JSON com o campo obrigatório: documento.',
        'campos_obrigatorios' => ['documento'],
    ]);
}

$documento = normalizarDocumento($data['documento']);
if (preg_match('/^[0-9]{11}$/D', $documento)) {
    $tipo = 'cpf';
} elseif (preg_match('/^[0-9A-Z]{12}[0-9]{2}$/D', $documento)) {
    $tipo = 'cnpj';
} else {
    reply(400, ['status' => 'erro', 'mensagem' => 'Informe um CPF (11 dígitos) ou um CNPJ (14 caracteres, numérico ou alfanumérico).']);
}
if ($tipo === 'cpf' && !cpfValido($documento)) {
    reply(400, ['status' => 'erro', 'mensagem' => 'CPF inválido: os dígitos verificadores não conferem.']);
}
if ($tipo === 'cnpj' && !cnpjValido($documento)) {
    reply(400, ['status' => 'erro', 'mensagem' => 'CNPJ inválido: os dígitos verificadores não conferem.']);
}

$consulta = CONSULTAS[$nomeConsulta];
$entrada = json_encode([
    'produto' => $consulta['produto'],
    'funcionalidade' => $consulta['funcionalidades'][$tipo],
    'tipoPessoa' => TIPOS_PESSOA[$tipo],
    'documento' => $documento,
]);

$pipes = [];
$process = proc_open(['node', __DIR__ . '/crawler.js'], [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
], $pipes, __DIR__, getenv());
if (!is_resource($process)) {
    reply(500, ['status' => 'erro', 'mensagem' => 'Não foi possível iniciar o navegador.']);
}
fwrite($pipes[0], $entrada);
fclose($pipes[0]);
$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);
stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exitCode = proc_close($process);

$result = json_decode((string) $output, true);
if (!is_array($result) || !isset($result['status'])) {
    reply(502, ['status' => 'erro', 'mensagem' => 'Falha ao executar a consulta no navegador.']);
}
if ($exitCode !== 0 || $result['status'] !== 'ok') {
    $codigo = (string) ($result['codigo'] ?? '');
    reply(STATUS_POR_CODIGO[$codigo] ?? 502, $result);
}
try {
    $resultado = estruturarResultado((string) ($result['resultado']['texto'] ?? ''));
} catch (RuntimeException $e) {
    error_log('resultado_nao_estruturado: ' . $e->getMessage());
    reply(502, [
        'status' => 'erro',
        'codigo' => 'resultado_nao_estruturado',
        'mensagem' => 'Não foi possível interpretar a tela de resultado do portal.',
    ]);
}
reply(200, [
    'status' => 'ok',
    'consulta' => $nomeConsulta,
    'tipo' => $tipo,
    'documento' => $documento,
    'resultado' => $resultado,
]);
