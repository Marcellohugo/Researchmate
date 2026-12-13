<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-import-type ReviewClaim from \App\Services\Reports\DraftEvidence
 *
 * @property array<string, ReviewClaim> $claims
 * @property array<string, array{grade:string, note?:string|null}> $ratings
 * @property array<string, string>|null $qualitative
 */
#[Fillable(['run_id', 'reviewer', 'reviewer_key', 'claims', 'ratings', 'qualitative'])]
class DraftAssessment extends Model
{
    protected function casts(): array
    {
        return ['claims' => 'array', 'ratings' => 'array', 'qualitative' => 'array'];
    }
}
