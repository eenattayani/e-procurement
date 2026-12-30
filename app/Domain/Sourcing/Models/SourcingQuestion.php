<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Peserta lain hanya membaca `published_question` dan `answer`, tanpa identitas penanya.
 *
 * @property int $id
 * @property int $package_id
 * @property int $participant_id
 * @property int $asked_by
 * @property string $question
 * @property string|null $published_question
 * @property string|null $answer
 * @property int|null $answered_by
 * @property Carbon|null $published_at
 */
class SourcingQuestion extends Model
{
    protected $fillable = ['question'];

    protected $attributes = ['published_question' => null, 'answer' => null, 'answered_by' => null, 'published_at' => null];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<SourcingParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SourcingParticipant::class, 'participant_id');
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'asked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }
}
