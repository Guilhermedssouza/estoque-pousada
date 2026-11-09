<?php
declare(strict_types=1);

namespace Estoque;

/** Erro previsto, mostrável ao funcionário (saldo insuficiente, lote vencido...). */
class ErroDeNegocio extends \RuntimeException
{
    public function __construct(string $mensagem, private string $codigo = 'erro', private array $extra = [])
    {
        parent::__construct($mensagem);
    }

    public function codigo(): string
    {
        return $this->codigo;
    }

    public function extra(): array
    {
        return $this->extra;
    }
}

/** Entrada inválida (quantidade zero, data mal formada, campo faltando). */
class ErroDeValidacao extends ErroDeNegocio
{
}

/** Operação válida, mas que exige um segundo "Confirmar" na tela. */
class PrecisaConfirmar extends ErroDeNegocio
{
}

/** A mesma chave de idempotência já foi gravada: nada novo a fazer. */
class JaRegistrado extends ErroDeNegocio
{
}

/** Login barrado por excesso de tentativas. */
class Bloqueado extends ErroDeNegocio
{
}
