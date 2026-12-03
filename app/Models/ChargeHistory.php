<?php

namespace App\Models;

use App\Enums\ChargeHistoryAction;
use Database\Factories\ChargeHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trilha de auditoria de edição/cancelamento de cobrança — dinheiro sendo
 * cobrado de um parceiro precisa de histórico mesmo sem tela dedicada no MVP.
 *
 * @property int $id
 * @property int $charge_id
 * @property int|null $user_id
 * @property ChargeHistoryAction $action
 * @property string|null $previous_charged_value
 * @property Carbon|null $previous_due_date
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['charge_id', 'user_id', 'action', 'previous_charged_value', 'previous_due_date', 'note'])]
class ChargeHistory extends Model
{
    /** @use HasFactory<ChargeHistoryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'action' => ChargeHistoryAction::class,
            'previous_charged_value' => 'decimal:2',
            'previous_due_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
