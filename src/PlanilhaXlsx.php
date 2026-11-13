<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Gera um arquivo .xlsx de verdade (Excel, LibreOffice, Google Planilhas),
 * sem Composer: um .xlsx é um zip de XMLs, e a extensão zip do PHP existe na
 * HostGator. Se a extensão faltar, quem chama cai para CSV (ver disponivel()).
 *
 * O que isto resolve em relação ao CSV:
 *  - largura de coluna certa (CSV abre com "#####" em data e hora);
 *  - datas e números de verdade, que dá para filtrar, ordenar e somar;
 *  - cabeçalho colorido, linha congelada, filtro e cores por tipo;
 *  - texto nunca vira fórmula: um "=1+1" digitado numa observação fica como
 *    texto (no CSV o Excel executaria).
 */
final class PlanilhaXlsx
{
    // Índices dos estilos em styles.xml (cellXfs). Manter na mesma ordem.
    public const S_PADRAO    = 0;
    public const S_CABECALHO = 1;
    public const S_TEXTO     = 2;
    public const S_INTEIRO   = 3;
    public const S_DECIMAL   = 4;
    public const S_DATA      = 5;
    public const S_DATAHORA  = 6;
    public const S_ENTRADA   = 7;
    public const S_SAIDA     = 8;
    public const S_DESCARTE  = 9;
    public const S_ID        = 10;
    public const S_CENTRO    = 11;
    public const S_ROTULO    = 12;
    public const S_TITULO    = 13;

    public static function disponivel(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    /** Célula de texto. */
    public static function texto(?string $valor, int $estilo = self::S_TEXTO): array
    {
        return ['t' => 's', 'v' => $valor ?? '', 's' => $estilo];
    }

    /** Célula numérica (int ou float). */
    public static function numero(int|float|null $valor, int $estilo = self::S_INTEIRO): array
    {
        return $valor === null ? ['t' => 'e', 's' => $estilo] : ['t' => 'n', 'v' => $valor, 's' => $estilo];
    }

    /** Data (sem hora) a partir de "dd/mm/aaaa". Vazia se não der para ler. */
    public static function data(?string $dmy, int $estilo = self::S_DATA): array
    {
        if ($dmy !== null && preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $dmy, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return ['t' => 'n', 'v' => self::serial((int) $m[3], (int) $m[2], (int) $m[1], 0, 0), 's' => $estilo];
        }
        return ['t' => 'e', 's' => $estilo];
    }

    /** Data e hora a partir de "dd/mm/aaaa hh:mm". */
    public static function dataHora(?string $dmyhm, int $estilo = self::S_DATAHORA): array
    {
        if ($dmyhm !== null && preg_match('#^(\d{2})/(\d{2})/(\d{4}) (\d{2}):(\d{2})$#', $dmyhm, $m)
            && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return ['t' => 'n', 'v' => self::serial((int) $m[3], (int) $m[2], (int) $m[1], (int) $m[4], (int) $m[5]), 's' => $estilo];
        }
        return ['t' => 'e', 's' => $estilo];
    }

    /** Número de série do Excel: dias desde 30/12/1899, hora como fração. */
    private static function serial(int $a, int $m, int $d, int $h, int $min): float
    {
        $dias = intdiv(gmmktime(0, 0, 0, $m, $d, $a), 86400) + 25569;
        return $dias + ($h * 60 + $min) / 1440;
    }

    /**
     * @param list<array{
     *   nome: string,
     *   colunas: list<array{titulo: string, largura: float}>,
     *   linhas: list<list<array|null>>,
     *   filtro?: bool,
     *   congelar?: bool
     * }> $abas
     * @return string conteúdo binário do .xlsx
     */
    public static function gerar(array $abas): string
    {
        if (!self::disponivel()) {
            throw new \RuntimeException('Extensão zip do PHP não está ativa.');
        }
        if ($abas === []) {
            throw new \InvalidArgumentException('Planilha sem abas.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new \RuntimeException('Sem pasta temporária.');
        }

        try {
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Não consegui criar o arquivo temporário.');
            }

            $tipos = '';
            $rels = '';
            $planilhas = '';
            $nomesDefinidos = '';
            foreach ($abas as $i => $aba) {
                $n = $i + 1;
                $zip->addFromString("xl/worksheets/sheet{$n}.xml", self::xmlAba($aba));
                $tipos .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
                $nome = self::nomeAba($aba['nome']);
                $planilhas .= '<sheet name="' . self::esc($nome) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
                if (!empty($aba['filtro']) && count($aba['linhas']) > 0) {
                    $ultima = self::coluna(count($aba['colunas']) - 1) . (count($aba['linhas']) + 1);
                    $nomesDefinidos .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\''
                        . self::esc($nome) . '\'!$A$1:$' . preg_replace('/(\d+)/', '$$1', $ultima) . '</definedName>';
                }
            }
            $estiloRel = 'rId' . (count($abas) + 1);
            $rels .= '<Relationship Id="' . $estiloRel . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

            $zip->addFromString('[Content_Types].xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . $tipos . '</Types>');

            $zip->addFromString('_rels/.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>');

            $zip->addFromString('xl/workbook.xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<bookViews><workbookView xWindow="0" yWindow="0" windowWidth="24000" windowHeight="12000"/></bookViews>'
                . '<sheets>' . $planilhas . '</sheets>'
                . ($nomesDefinidos !== '' ? '<definedNames>' . $nomesDefinidos . '</definedNames>' : '')
                . '</workbook>');

            $zip->addFromString('xl/_rels/workbook.xml.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');

            $zip->addFromString('xl/styles.xml', self::xmlEstilos());

            if ($zip->close() !== true) {
                throw new \RuntimeException('Não consegui fechar o arquivo.');
            }
            $conteudo = file_get_contents($tmp);
            if ($conteudo === false || $conteudo === '') {
                throw new \RuntimeException('Arquivo gerado vazio.');
            }
            return $conteudo;
        } finally {
            @unlink($tmp);
        }
    }

    // ------------------------------------------------------------------ aba

    private static function xmlAba(array $aba): string
    {
        $colunas = $aba['colunas'];
        $linhas = $aba['linhas'];
        $nCol = count($colunas);
        $ultimaColuna = self::coluna($nCol - 1);
        $ultimaLinha = count($linhas) + 1;

        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="A1:' . $ultimaColuna . $ultimaLinha . '"/>'
            . '<sheetViews><sheetView showGridLines="0" workbookViewId="0">';
        if (($aba['congelar'] ?? true) === true) {
            $x .= '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>';
        }
        $x .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="18" customHeight="1"/><cols>';
        foreach ($colunas as $i => $c) {
            $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . number_format((float) $c['largura'], 2, '.', '') . '" customWidth="1"/>';
        }
        $x .= '</cols><sheetData>';

        // Cabeçalho
        $x .= '<row r="1" ht="26" customHeight="1">';
        foreach ($colunas as $i => $c) {
            $x .= self::celulaTexto(self::coluna($i) . '1', (string) $c['titulo'], self::S_CABECALHO);
        }
        $x .= '</row>';

        foreach ($linhas as $k => $linha) {
            $r = $k + 2;
            $x .= '<row r="' . $r . '" ht="20" customHeight="1">';
            for ($i = 0; $i < $nCol; $i++) {
                $ref = self::coluna($i) . $r;
                $cel = $linha[$i] ?? null;
                if ($cel === null || ($cel['t'] ?? 'e') === 'e') {
                    $x .= '<c r="' . $ref . '" s="' . (int) ($cel['s'] ?? self::S_TEXTO) . '"/>';
                } elseif ($cel['t'] === 'n') {
                    $v = is_int($cel['v']) ? (string) $cel['v'] : rtrim(rtrim(number_format((float) $cel['v'], 9, '.', ''), '0'), '.');
                    $x .= '<c r="' . $ref . '" s="' . (int) $cel['s'] . '"><v>' . $v . '</v></c>';
                } else {
                    $x .= self::celulaTexto($ref, (string) $cel['v'], (int) $cel['s']);
                }
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';

        if (!empty($aba['filtro']) && count($linhas) > 0) {
            $x .= '<autoFilter ref="A1:' . $ultimaColuna . $ultimaLinha . '"/>';
        }
        $x .= '<pageMargins left="0.4" right="0.4" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
        return $x;
    }

    /** Texto como string embutida: nunca é interpretado como fórmula. */
    private static function celulaTexto(string $ref, string $valor, int $estilo): string
    {
        if ($valor === '') {
            return '<c r="' . $ref . '" s="' . $estilo . '"/>';
        }
        return '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($valor) . '</t></is></c>';
    }

    private static function xmlEstilos(): string
    {
        $borda = '<border><left/><right/><top/><bottom style="thin"><color rgb="FFD8E2DD"/></bottom><diagonal/></border>';
        $fonte = static fn (string $cor, bool $negrito, int $tam = 11): string =>
            '<font>' . ($negrito ? '<b/>' : '') . '<sz val="' . $tam . '"/><color rgb="FF' . $cor . '"/><name val="Calibri"/><family val="2"/></font>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="4">'
            . '<numFmt numFmtId="164" formatCode="#,##0;[Red]\-#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0.0##;[Red]\-#,##0.0##"/>'
            . '<numFmt numFmtId="166" formatCode="dd/mm/yyyy"/>'
            . '<numFmt numFmtId="167" formatCode="dd/mm/yyyy\ hh:mm"/>'
            . '</numFmts>'
            . '<fonts count="7">'
            . $fonte('14211C', false)      // 0 normal
            . $fonte('FFFFFF', true)       // 1 cabeçalho
            . $fonte('0E8A67', true)       // 2 entrada
            . $fonte('B45309', true)       // 3 saída
            . $fonte('991B1B', true)       // 4 descarte
            . $fonte('14211C', true)       // 5 rótulo
            . $fonte('0E8A67', true, 14)   // 6 título
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0E8A67"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $borda . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="14">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                                                                       // 0
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1" indent="1"/></xf>' // 1
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'                         // 2
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" indent="1"/></xf>' // 3
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" indent="1"/></xf>' // 4
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'  // 5
            . '<xf numFmtId="167" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'  // 6
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'           // 7
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'           // 8
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'           // 9
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 10
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'                 // 11
            . '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'           // 12
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'                                     // 13
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    // ------------------------------------------------------------ utilitários

    /** 0 -> A, 25 -> Z, 26 -> AA. */
    private static function coluna(int $i): string
    {
        $s = '';
        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }

    private static function nomeAba(string $nome): string
    {
        $nome = str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $nome);
        $nome = trim($nome) !== '' ? trim($nome) : 'Planilha';
        return preg_match('/^.{0,31}/us', $nome, $m) === 1 ? $m[0] : substr($nome, 0, 31);
    }

    /** Escapa para XML e tira caracteres que o formato proíbe. */
    private static function esc(string $s): string
    {
        $limpo = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
        if ($limpo === null) { // UTF-8 inválido
            $limpo = (string) @iconv('UTF-8', 'UTF-8//IGNORE', $s);
        }
        return htmlspecialchars($limpo, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
