<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Quantidades em MILÉSIMOS inteiros, nunca float.
 *
 * A coluna é DECIMAL(12,3). Somar float em PHP (0.1 + 0.2) erra na terceira
 * casa, e esse erro viraria divergência de saldo. Aqui tudo é int: 2,5 KG
 * vira 2500. A conversão para texto só acontece na hora de gravar.
 */
final class Quantidade
{
    public const ESCALA = 1000;

    /** Aceita "2,5", "2.5", "2", 2.5, "-3.000" (formato do SUM do MySQL). */
    public static function paraMilesimos(string|int|float $valor): int
    {
        if (is_int($valor)) {
            return $valor * self::ESCALA;
        }
        $texto = trim(is_float($valor) ? sprintf('%.3F', $valor) : (string) $valor);
        $texto = str_replace(',', '.', $texto);

        if (!preg_match('/^-?\d{1,9}(\.\d{1,3})?$/', $texto)) {
            throw new ErroDeValidacao('Quantidade inválida: use até 3 casas decimais.', 'quantidade_invalida');
        }

        $negativo = str_starts_with($texto, '-');
        $texto = ltrim($texto, '-');
        [$inteiro, $fracao] = array_pad(explode('.', $texto, 2), 2, '0');
        $milesimos = ((int) $inteiro) * self::ESCALA + (int) str_pad($fracao, 3, '0');

        return $negativo ? -$milesimos : $milesimos;
    }

    /** Volta para o texto que o PDO grava em DECIMAL(12,3): "2.500". */
    public static function paraTexto(int $milesimos): string
    {
        $sinal = $milesimos < 0 ? '-' : '';
        $abs = abs($milesimos);
        return sprintf('%s%d.%03d', $sinal, intdiv($abs, self::ESCALA), $abs % self::ESCALA);
    }

    /** Texto para o funcionário ler: 2,5 em vez de 2.500. Corta zeros à toa. */
    public static function paraHumano(int $milesimos, string $unidade = ''): string
    {
        $abs = abs($milesimos);
        $inteiro = intdiv($abs, self::ESCALA);
        $resto = $abs % self::ESCALA;
        $texto = $resto === 0
            ? (string) $inteiro
            : rtrim(sprintf('%d,%03d', $inteiro, $resto), '0');
        $texto = ($milesimos < 0 ? '-' : '') . $texto;
        return $unidade === '' ? $texto : $texto . ' ' . $unidade;
    }

    /**
     * Unidade que não aceita decimal (UN, PCT, CX...) só aceita inteiro.
     * Regra do projeto: por enquanto só KG aceita fração.
     */
    public static function validarUnidade(int $milesimos, bool $permiteDecimal, string $unidade): void
    {
        if (!$permiteDecimal && $milesimos % self::ESCALA !== 0) {
            throw new ErroDeValidacao(
                sprintf('%s só aceita quantidade inteira. Digite um número sem vírgula.', $unidade),
                'unidade_sem_decimal'
            );
        }
    }
}
