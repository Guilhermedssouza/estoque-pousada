<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Única fonte de "agora" do sistema.
 *
 * Grava em UTC, decide "hoje" em America/Sao_Paulo. O fuso do servidor da
 * HostGator é desconhecido e pode mudar sem aviso, então nada de CURDATE()
 * nem NOW() do MySQL em lugar nenhum.
 *
 * Nos testes, injeta-se um instante fixo para provar vencimento e bloqueio
 * de PIN sem depender do relógio da máquina.
 */
final class Relogio
{
    public const FUSO_LOCAL = 'America/Sao_Paulo';

    private ?\DateTimeImmutable $fixo;

    public function __construct(?string $instanteUtcFixo = null)
    {
        $this->fixo = $instanteUtcFixo === null
            ? null
            : new \DateTimeImmutable($instanteUtcFixo, new \DateTimeZone('UTC'));
    }

    public function agora(): \DateTimeImmutable
    {
        return $this->fixo ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /** Instante para gravar nas colunas DATETIME (sempre UTC). */
    public function agoraUtc(): string
    {
        return $this->agora()->format('Y-m-d H:i:s');
    }

    /** Data de hoje no fuso da pousada. É o "hoje" que decide vencimento. */
    public function hoje(): string
    {
        return $this->agora()->setTimezone(new \DateTimeZone(self::FUSO_LOCAL))->format('Y-m-d');
    }

    /** Instante de N minutos atrás, em UTC, para janelas de tentativa de login. */
    public function minutosAtrasUtc(int $minutos): string
    {
        return $this->agora()->sub(new \DateInterval('PT' . $minutos . 'M'))->format('Y-m-d H:i:s');
    }

    /** Converte um DATETIME em UTC do banco para exibição em America/Sao_Paulo. */
    public static function paraExibicao(string $datetimeUtc): string
    {
        $d = new \DateTimeImmutable($datetimeUtc, new \DateTimeZone('UTC'));
        return $d->setTimezone(new \DateTimeZone(self::FUSO_LOCAL))->format('d/m/Y H:i');
    }
}
