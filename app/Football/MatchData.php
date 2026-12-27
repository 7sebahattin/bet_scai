<?php
declare(strict_types=1);

namespace App\Football;

/** Kaynaktan okunan tek maç. */
final readonly class MatchData
{
    public function __construct(
        public int $round,
        public string $home,
        public string $away,
        public string $localDate,
        /** UTC, bilinmiyorsa null */
        public ?string $kickoff,
        public bool $dateConfirmed,
        /** Yalnızca biten maçta dolu */
        public ?int $homeScore = null,
        public ?int $awayScore = null,
    ) {
    }

    public function finished(): bool
    {
        return $this->homeScore !== null && $this->awayScore !== null;
    }
}
