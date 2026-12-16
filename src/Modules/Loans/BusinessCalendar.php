<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use DateTimeImmutable;

final class BusinessCalendar
{
    /** @param array<string,string> $holidays tanggal (Y-m-d) => nama hari libur */
    public function __construct(private array $holidays)
    {
    }

    public function closedReason(DateTimeImmutable $d): ?string
    {
        $key = $d->format('Y-m-d');
        if (isset($this->holidays[$key])) {
            return 'hari libur (' . $this->holidays[$key] . ')';
        }
        if ((int) $d->format('N') >= 6) {
            return 'akhir pekan';
        }
        return null;
    }

    public function isOpen(DateTimeImmutable $d): bool
    {
        return $this->closedReason($d) === null;
    }

    /** Hari buka terdekat, termasuk $d sendiri. */
    public function nextOpenDay(DateTimeImmutable $d): DateTimeImmutable
    {
        for ($i = 0; $i < 60 && !$this->isOpen($d); $i++) {
            $d = $d->modify('+1 day');
        }
        return $d;
    }

    public function addBusinessDays(DateTimeImmutable $d, int $days): DateTimeImmutable
    {
        while ($days > 0) {
            $d = $d->modify('+1 day');
            if ($this->isOpen($d)) {
                $days--;
            }
        }
        return $d;
    }

    /** @return array<string,string> hari libur mulai $from, urut tanggal */
    public function upcoming(DateTimeImmutable $from, int $limit): array
    {
        $out = array_filter($this->holidays, static fn ($k) => $k >= $from->format('Y-m-d'), ARRAY_FILTER_USE_KEY);
        ksort($out);
        return array_slice($out, 0, $limit, true);
    }
}
