<?php

namespace App\Console\Commands;

use App\Actions\League\CalculateRankingsAction;
use App\Models\Scoreboard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('predictions:compare-rankings {--board= : Local group ID}')]
#[Description('Compare tiebreaks with existing points, without writing or recalculating awards')]
class CompareGroupRankings extends Command
{
    public function handle(CalculateRankingsAction $rankings): int
    {
        $id = $this->option('board');
        if ($id !== null && (! ctype_digit($id) || ! Scoreboard::whereKey($id)->exists())) {
            $this->error('Onbekende groep.');

            return self::FAILURE;
        }
        foreach (Scoreboard::when($id, fn ($query) => $query->whereKey($id))->lazyById(100) as $board) {
            $changes = DB::transaction(function () use ($board, $rankings): int {
                $legacy = clone $board;
                $legacy->ranking_version = 1;
                $next = clone $board;
                $next->ranking_version = 2;
                $original = $rankings->execute($legacy->rankedUsers()->get())->pluck('rank', 'id');

                return $rankings->execute($next->rankedUsers()->get())->filter(fn ($user) => $original->get($user->id) !== $user->rank)->count();
            });
            $this->line("Groep {$board->id} | gewijzigde posities {$changes}");
        }

        return self::SUCCESS;
    }
}
