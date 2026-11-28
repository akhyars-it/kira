<?php

namespace App\Models;

use Database\Factories\SavingsGoalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingsGoal extends Model
{
    /** @use HasFactory<SavingsGoalFactory> */
    use HasFactory;

    public const ICONS = [
        'flag', 'home', 'car', 'plane', 'graduation-cap', 'heart',
        'smartphone', 'laptop', 'gift', 'piggy-bank', 'shield', 'moon',
    ];

    protected $guarded = [];

    protected $attributes = [
        'saved_sen' => 0,
    ];

    protected function casts(): array
    {
        return [
            'target_sen' => 'integer',
            'saved_sen' => 'integer',
            'monthly_target_sen' => 'integer',
            'deadline' => 'date:Y-m-d',
        ];
    }

    /**
     * Move the saved amount and keep the status in step with the target.
     */
    public function applyContribution(int $amountSen): void
    {
        $this->saved_sen = max(0, $this->saved_sen + $amountSen);
        $this->status = $this->saved_sen >= $this->target_sen ? 'completed' : 'active';
        $this->save();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
