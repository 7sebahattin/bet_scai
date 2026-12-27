<?php
declare(strict_types=1);

namespace App\Basketball;

/** Kaynaktan okunan tek NBA maçı. */
final readonly class NbaGame
{
    /** @param array{id: int, name: string, conference: string} $home @param array{id: int, name: string, conference: string} $away */
    public function __construct(
        public int $id,
        /** ABD takvimi */
        public string $date,
        /** UTC */
        public ?string $kickoff,
        public array $home,
        public array $away,
        /** scheduled, finished veya postponed */
        public string $status,
        public bool $playoffs,
        /** Uzatma dahil; yalnızca biten maçta dolu */
        public ?int $homeScore = null,
        public ?int $awayScore = null,
        /** Dört çeyrek; kaynak çeyrekleri vermediyse boş */
        public ?int $homeRegular = null,
        public ?int $awayRegular = null,
    ) {
    }
}
