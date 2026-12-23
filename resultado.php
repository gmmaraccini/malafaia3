<?php
declare(strict_types=1);

const TITULOS_SECAO = [
    "\nMais informações",
    "\nDADOS ADICIONAIS DE CONTATO",
    "\nRegistros de inadimplência - SPC",
    "\nALGUMAS ANOTAÇÕES",
    "\nPendências financeiras Serasa",
    "\nCheques sem fundo - ccf",
    "\nProtestos",
    "\nConsultas realizadas no SPC e Serasa",
    "\nCAPITAL SOCIAL",
    "\nCOMPLEMENTE SUA CONSULTA",
];

const CHAVES_RESUMO = [
    'Dados de Contato' => 'dados_contato',
    'Registro de SPC' => 'spc',
    'Pendências Financeiras Serasa' => 'pendencias_financeiras_serasa',
    'Protesto' => 'protesto',
    'Cheque - Contra Ordem - Outras Ocorrências' => 'cheque_contra_ordem_outras_ocorrencias',
    'Informações do Poder Judiciário' => 'poder_judiciario',
    'Registro de Cheque Lojista' => 'cheque_lojista',
    'Cheques Sem Fundo - CCF' => 'ccf',
    'Cheque Sem Fundo Varejo' => 'cheque_sem_fundo_varejo',
    'Consulta Online ao Banco' => 'consulta_online_banco',
    'Contra-Ordem' => 'contra_ordem',
    'Contra-Ordem Docto.Diferente do Consultado' => 'contra_ordem_documento_diferente',
    'Crédito Concedido' => 'credito_concedido',
    'Alerta de Documentos' => 'alerta_documentos',
    'Consulta realizada' => 'consultas_realizadas',
];

const CHAVES_RESTRICAO = [
    'spc',
    'pendencias_financeiras_serasa',
    'protesto',
    'cheque_contra_ordem_outras_ocorrencias',
    'poder_judiciario',
    'cheque_lojista',
    'ccf',
    'cheque_sem_fundo_varejo',
];

function secaoTexto(string $texto, string $titulo): string
{
    $inicio = strpos($texto, $titulo);
    if ($inicio === false) {
        return '';
    }
    $resto = substr($texto, $inicio + strlen($titulo));
    $corte = strlen($resto);
    foreach (TITULOS_SECAO as $outro) {
        if ($outro === $titulo) {
            continue;
        }
        $posicao = strpos($resto, $outro);
        if ($posicao !== false && $posicao < $corte) {
            $corte = $posicao;
        }
    }
    return substr($resto, 0, $corte);
}

function numeroBr(?string $valor): ?float
{
    if ($valor === null) {
        return null;
    }
    $valor = trim(str_replace(['R$', '(total)'], '', $valor));
    if ($valor === '' || $valor === '-') {
        return null;
    }
    return (float) str_replace(',', '.', str_replace('.', '', $valor));
}

function inteiroOuNulo(?string $valor): ?int
{
    if ($valor === null) {
        return null;
    }
    $valor = trim($valor);
    return ctype_digit($valor) ? (int) $valor : null;
}

function dataBr(?string $valor): ?string
{
    if ($valor !== null && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', trim($valor), $m) === 1) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    return null;
}

function dataHoraBr(?string $valor): ?string
{
    if ($valor !== null && preg_match('/^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}:\d{2}(?::\d{2})?)$/', trim($valor), $m) === 1) {
        $hora = strlen($m[4]) === 5 ? $m[4] . ':00' : $m[4];
        return $m[3] . '-' . $m[2] . '-' . $m[1] . 'T' . $hora . '-03:00';
    }
    return null;
}

function mesAnoBr(?string $valor): ?string
{
    if ($valor !== null && preg_match('/^(\d{2})\/(\d{4})$/', trim($valor), $m) === 1) {
        return $m[2] . '-' . $m[1];
    }
    return null;
}

function textoOuNulo(?string $valor): ?string
{
    if ($valor === null) {
        return null;
    }
    $valor = trim($valor);
    return ($valor === '' || $valor === '-') ? null : $valor;
}

function valorRotulo(string $bloco, string $rotulo): ?string
{
    $padrao = '/^' . preg_quote($rotulo, '/') . '[ \t]*\n+([^\n]+)/mu';
    if (preg_match($padrao, $bloco, $m) !== 1) {
        return null;
    }
    return textoOuNulo($m[1]);
}

function cidadeUf(?string $valor): array
{
    $valor = textoOuNulo($valor);
    if ($valor !== null && preg_match('/^(.*?)\s*\/\s*([A-Z]{2})$/u', $valor, $m) === 1) {
        return ['cidade' => $m[1], 'uf' => $m[2]];
    }
    return ['cidade' => $valor, 'uf' => null];
}

function chaveResumo(string $rotulo): string
{
    if (isset(CHAVES_RESUMO[$rotulo])) {
        return CHAVES_RESUMO[$rotulo];
    }
    $semAcento = strtr($rotulo, 'ÁÀÂÃÉÊÍÓÔÕÚÇáàâãéêíóôõúç', 'AAAAEEIOOOUCaaaaeeiooouc');
    return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($semAcento)), '_');
}

function parseCabecalho(string $texto): array
{
    $operador = null;
    $dataHora = null;
    if (preg_match('/Operador:\s*(.+?)\s+Data\/Hora:\s*(\d{2})\.(\d{2})\.(\d{4})\s*\|\s*(\d{2}:\d{2})/u', $texto, $m) === 1) {
        $operador = trim($m[1]);
        $dataHora = $m[4] . '-' . $m[3] . '-' . $m[2] . 'T' . $m[5] . ':00-03:00';
    }
    $produto = null;
    if (preg_match('/Produto:\s*(.+?)\s+Imprimir/u', $texto, $m) === 1) {
        $produto = trim($m[1]);
    }
    $protocolo = null;
    if (preg_match('/N[úu]mero do Protocolo:\s*([0-9.\-]+)/u', $texto, $m) === 1) {
        $protocolo = $m[1];
    }
    return [
        'produto' => $produto,
        'operador' => $operador,
        'data_hora' => $dataHora,
        'protocolo' => $protocolo,
    ];
}

function parseResumo(string $bloco): array
{
    $resumo = [];
    preg_match_all('/^\t(.+?) :\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)$/mu', $bloco, $linhas, PREG_SET_ORDER);
    foreach ($linhas as $linha) {
        $quantidade = inteiroOuNulo($linha[2]);
        $observacao = null;
        if ($quantidade === null && textoOuNulo($linha[2]) !== null) {
            $observacao = trim($linha[2]);
        }
        $resumo[chaveResumo(trim($linha[1]))] = [
            'quantidade' => $quantidade ?? 0,
            'ultima_ocorrencia' => mesAnoBr($linha[3]),
            'valor_total' => numeroBr($linha[4]),
            'observacao' => $observacao,
        ];
    }
    return $resumo;
}

function parseEndereco(string $bloco): ?array
{
    if (preg_match('/^Endereço:[ \t]*\n((?:[^\n]+\n)+?)CEP:\s*([0-9-]+)/mu', $bloco, $m) !== 1) {
        return null;
    }
    $linhas = [];
    foreach (explode("\n", trim($m[1])) as $linha) {
        $linha = trim($linha);
        if ($linha !== '') {
            $linhas[] = $linha;
        }
    }
    $cidade = null;
    $uf = null;
    $ultima = (string) end($linhas);
    if (preg_match('/^(.+?)\s+-\s+([A-Z]{2})$/u', $ultima, $c) === 1) {
        $cidade = $c[1];
        $uf = $c[2];
        array_pop($linhas);
    }
    return [
        'descricao' => rtrim(implode(' ', $linhas), ', '),
        'cidade' => $cidade,
        'uf' => $uf,
        'cep' => $m[2],
    ];
}

function parseSituacao(?string $valor): ?array
{
    if ($valor === null) {
        return null;
    }
    if (preg_match('/^(.+?) atualizado em (.+)$/u', $valor, $m) !== 1) {
        return ['descricao' => $valor, 'atualizado_em' => null];
    }
    $atualizado = null;
    if (preg_match('/(\d{2})\/(\d{2})\/(\d{4}) às (\d{2}:\d{2})/u', $m[2], $d) === 1) {
        $atualizado = $d[3] . '-' . $d[2] . '-' . $d[1] . 'T' . $d[4] . ':00-03:00';
    } elseif (preg_match('/(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})/', $m[2], $d) === 1) {
        $atualizado = $d[1] . 'T' . $d[2] . '-03:00';
    }
    return ['descricao' => trim($m[1]), 'atualizado_em' => $atualizado];
}

function parseConsumidor(string $resumoBloco, string $cadastroBloco, string $texto): array
{
    $ehPj = valorRotulo($resumoBloco, 'CNPJ:') !== null;
    $documento = $ehPj ? valorRotulo($resumoBloco, 'CNPJ:') : valorRotulo($resumoBloco, 'CPF:');
    if ($documento === null) {
        throw new RuntimeException('documento não encontrado no resumo');
    }
    $documento = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $documento));
    $comuns = [
        'documento' => $documento,
        'endereco' => parseEndereco($cadastroBloco),
        'telefone_celular' => valorRotulo($cadastroBloco, 'Telefone Celular:'),
        'telefone_fixo' => valorRotulo($cadastroBloco, 'Telefone Fixo:'),
        'email' => valorRotulo($cadastroBloco, 'Email:'),
    ];
    if ($ehPj) {
        $capital = null;
        if (preg_match('/Capital Social:\s*\n+([^\n]+)/u', secaoTexto($texto, "\nCAPITAL SOCIAL"), $m) === 1) {
            $capital = numeroBr($m[1]);
        }
        return array_merge([
            'tipo' => 'pessoa_juridica',
            'razao_social' => valorRotulo($resumoBloco, 'Razão Social:'),
            'situacao_documento' => parseSituacao(valorRotulo($cadastroBloco, 'Situação do CNPJ:')),
            'data_fundacao' => dataBr(valorRotulo($cadastroBloco, 'Data da Fundação:')),
            'capital_social' => $capital,
        ], $comuns, [
            'nome_comercial' => null,
            'natureza_juridica' => null,
            'atividade_economica_principal' => null,
            'atividades_economicas_secundarias' => null,
        ]);
    }
    $nascimento = valorRotulo($cadastroBloco, 'Data de Nascimento:');
    $idade = null;
    if ($nascimento !== null && preg_match('/\((\d+) anos?\)/u', $nascimento, $m) === 1) {
        $idade = (int) $m[1];
    }
    return array_merge([
        'tipo' => 'pessoa_fisica',
        'nome' => valorRotulo($resumoBloco, 'Nome:'),
        'data_nascimento' => dataBr($nascimento === null ? null : substr($nascimento, 0, 10)),
        'idade' => $idade,
        'situacao_documento' => parseSituacao(valorRotulo($cadastroBloco, 'Situação do CPF:')),
        'data_inscricao' => dataBr(valorRotulo($cadastroBloco, 'Data de inscrição do CPF:')),
    ], $comuns, [
        'nome_mae' => null,
        'nome_pai' => null,
        'sexo' => null,
        'estado_civil' => null,
        'signo' => null,
        'numero_rg' => null,
        'uf_rg' => null,
        'numero_titulo_eleitor' => null,
        'pessoa_estrangeira' => null,
        'regiao_origem_cpf' => null,
        'telefone_residencial' => null,
        'telefone_comercial' => null,
    ]);
}

function parseContatos(string $bloco): array
{
    $mapa = [
        'Endereços' => 'enderecos',
        'Email' => 'emails',
        'Tel. Fixo' => 'telefones_fixos',
        'Tel. Celular' => 'telefones_celulares',
    ];
    $contatos = [
        'enderecos' => [],
        'emails' => [],
        'telefones_fixos' => [],
        'telefones_celulares' => [],
    ];
    $atual = null;
    foreach (explode("\n", $bloco) as $linha) {
        $linha = trim($linha);
        if (isset($mapa[$linha])) {
            $atual = $mapa[$linha];
            continue;
        }
        if ($atual !== null && $linha !== '' && $linha !== '-') {
            $contatos[$atual][] = $linha;
        }
    }
    foreach ($contatos as $chave => $lista) {
        $contatos[$chave] = array_values(array_unique($lista));
    }
    return $contatos;
}

function parseSpc(string $bloco): array
{
    $padrao = '/^\d+\tData Inclus[^\n]*\n([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\nValor\t[^\n]*\n([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)/mu';
    preg_match_all($padrao, $bloco, $linhas, PREG_SET_ORDER);
    $itens = [];
    foreach ($linhas as $l) {
        $local = cidadeUf($l[7]);
        $itens[] = [
            'data_inclusao' => dataBr($l[1]),
            'data_vencimento' => dataBr($l[2]),
            'contrato' => textoOuNulo($l[3]),
            'papel' => textoOuNulo($l[4]),
            'valor' => numeroBr($l[5]),
            'associado' => textoOuNulo($l[6]),
            'cidade' => $local['cidade'],
            'uf' => $local['uf'],
            'origem' => textoOuNulo($l[8]),
        ];
    }
    return $itens;
}

function parsePendencias(string $bloco): array
{
    $totais = ['ocorrencia_mais_antiga' => null, 'ocorrencia_mais_recente' => null, 'valor_total' => null];
    if (preg_match('/Valor Total\s*\n+(\d{2}\/\d{4})\t(\d{2}\/\d{4})\t([0-9.,]+)/u', $bloco, $m) === 1) {
        $totais = [
            'ocorrencia_mais_antiga' => mesAnoBr($m[1]),
            'ocorrencia_mais_recente' => mesAnoBr($m[2]),
            'valor_total' => numeroBr($m[3]),
        ];
    }
    preg_match_all('/^(\d{2}\/\d{2}\/\d{4})\t([^\t\n]*)\tR\$ ([0-9.,]+)\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\t/mu', $bloco, $linhas, PREG_SET_ORDER);
    $itens = [];
    foreach ($linhas as $l) {
        $itens[] = [
            'data_ocorrencia' => dataBr($l[1]),
            'modalidade' => textoOuNulo($l[2]),
            'valor' => numeroBr($l[3]),
            'contrato' => textoOuNulo($l[4]),
            'avalista' => mb_strtolower(trim($l[5])) === 'sim',
            'origem' => textoOuNulo($l[6]),
            'cidade' => textoOuNulo($l[7]),
        ];
    }
    return array_merge($totais, ['itens' => $itens]);
}

function parseCcf(string $bloco): array
{
    $padrao = '/(\d{2}\/\d{2}\/\d{4})\t(\d+) - ([^\t\n]*)\t([^\t\n]*)\nQuantidade\t[^\n]*\n(\d+)\t(\S+) - ([^\t\n]*)\t([^\n]*)/u';
    preg_match_all($padrao, $bloco, $linhas, PREG_SET_ORDER);
    $itens = [];
    foreach ($linhas as $l) {
        $itens[] = [
            'ultimo_cheque' => dataBr($l[1]),
            'banco' => ['codigo' => $l[2], 'nome' => trim($l[3])],
            'agencia' => textoOuNulo($l[4]),
            'quantidade' => (int) $l[5],
            'motivo' => ['codigo' => $l[6], 'descricao' => trim($l[7])],
            'origem' => textoOuNulo($l[8]),
        ];
    }
    return $itens;
}

function parseProtestos(string $bloco): array
{
    $totais = ['ocorrencia_mais_antiga' => null, 'ocorrencia_mais_recente' => null, 'valor_total' => null];
    if (preg_match('/Valor Total:\s*\n+(\d{2}\/\d{2}\/\d{4})\t(\d{2}\/\d{2}\/\d{4})\t([0-9.,]+)/u', $bloco, $m) === 1) {
        $totais = [
            'ocorrencia_mais_antiga' => dataBr($m[1]),
            'ocorrencia_mais_recente' => dataBr($m[2]),
            'valor_total' => numeroBr($m[3]),
        ];
    }
    preg_match_all('/^(\d{2}\/\d{2}\/\d{4})\tR\$ ([0-9.,]+)\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)\t/mu', $bloco, $linhas, PREG_SET_ORDER);
    $itens = [];
    foreach ($linhas as $l) {
        $itens[] = [
            'data_protesto' => dataBr($l[1]),
            'valor' => numeroBr($l[2]),
            'cartorio' => textoOuNulo($l[3]),
            'cidade' => textoOuNulo($l[4]),
            'uf' => textoOuNulo($l[5]),
            'natureza' => textoOuNulo($l[6]),
        ];
    }
    return array_merge($totais, ['itens' => $itens]);
}

function parseConsultasRealizadas(string $bloco): array
{
    $periodo = [];
    foreach ([30, 90, 180] as $dias) {
        $valor = null;
        if (preg_match('/Últimos ' . $dias . ' dias[ \t]+(\d+)/u', $bloco, $m) === 1) {
            $valor = (int) $m[1];
        }
        $periodo['ultimos_' . $dias . '_dias'] = $valor;
    }
    preg_match_all('/^\d+\t(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})\t([^\t\n]*)\t([^\t\n]*)\t([^\t\n]*)$/mu', $bloco, $linhas, PREG_SET_ORDER);
    $itens = [];
    foreach ($linhas as $l) {
        $local = cidadeUf($l[3]);
        $itens[] = [
            'data_consulta' => dataHoraBr($l[1]),
            'associado' => textoOuNulo($l[2]),
            'cidade' => $local['cidade'],
            'uf' => $local['uf'],
            'origem' => textoOuNulo($l[4]),
        ];
    }
    return array_merge($periodo, ['itens' => $itens]);
}

function estruturarResultado(string $texto): array
{
    $texto = str_replace(["\xC2\xA0", "\r"], [' ', ''], $texto);
    $inicioResumo = strpos($texto, 'Resumo das ocorrências');
    $inicioCadastro = strpos($texto, "\nMais informações");
    if (stripos($texto, 'Resultado SPC MAXI') === false || $inicioResumo === false || $inicioCadastro === false) {
        throw new RuntimeException('tela de resultado não reconhecida');
    }
    $resumoBloco = substr($texto, $inicioResumo, $inicioCadastro - $inicioResumo);
    $cadastroBloco = secaoTexto($texto, "\nMais informações");
    $resumo = parseResumo($resumoBloco);
    if ($resumo === []) {
        throw new RuntimeException('resumo das ocorrências vazio');
    }
    $restricao = false;
    foreach (CHAVES_RESTRICAO as $chave) {
        if (isset($resumo[$chave]) && $resumo[$chave]['quantidade'] > 0) {
            $restricao = true;
        }
    }
    $spc = parseSpc(secaoTexto($texto, "\nRegistros de inadimplência - SPC"));
    $pendencias = parsePendencias(secaoTexto($texto, "\nPendências financeiras Serasa"));
    $protestos = parseProtestos(secaoTexto($texto, "\nProtestos"));
    $conferencias = [
        'spc' => count($spc),
        'pendencias_financeiras_serasa' => count($pendencias['itens']),
        'protesto' => count($protestos['itens']),
    ];
    $avisos = [];
    foreach ($conferencias as $chave => $encontrados) {
        $esperados = $resumo[$chave]['quantidade'] ?? 0;
        if ($esperados !== $encontrados) {
            $avisos[] = 'Divergência em ' . $chave . ': resumo informa ' . $esperados . ' e foram lidos ' . $encontrados . '.';
        }
    }
    $resultado = array_merge(parseCabecalho($texto), [
        'restricao' => $restricao,
        'consumidor' => parseConsumidor($resumoBloco, $cadastroBloco, $texto),
        'resumo' => $resumo,
        'contatos_adicionais' => parseContatos(secaoTexto($texto, "\nDADOS ADICIONAIS DE CONTATO")),
        'spc' => $spc,
        'pendencias_financeiras_serasa' => $pendencias,
        'ccf' => parseCcf(secaoTexto($texto, "\nCheques sem fundo - ccf")),
        'protestos' => $protestos,
        'consultas_realizadas' => parseConsultasRealizadas(secaoTexto($texto, "\nConsultas realizadas no SPC e Serasa")),
        'ultimo_telefone_informado' => null,
        'ultimo_endereco_informado' => null,
        'contumacia' => null,
        'dados_agencia_bancaria' => null,
    ]);
    if ($avisos !== []) {
        $resultado['avisos'] = $avisos;
    }
    return $resultado;
}
