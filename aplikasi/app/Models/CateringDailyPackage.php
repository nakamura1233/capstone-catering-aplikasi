<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CateringDailyPackage extends Model
{
    public const MAX_UNIT_PRICE = 1_000_000;

    public const SESSION_ALL = 'semua';

    public const SESSION_OPTIONS = [
        self::SESSION_ALL => 'Siang & Sore (semua sesi)',
        'siang' => 'Siang saja',
        'sore' => 'Sore saja',
    ];

    protected $fillable = ['service_date', 'meal_session', 'name', 'contents', 'unit_price', 'active', 'photo_path'];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['service_date' => 'immutable_date', 'unit_price' => 'integer', 'active' => 'boolean'];
    }

    /** @param Builder<self> $query @return Builder<self> */
    public function scopeForMealSession(Builder $query, string $mealSession): Builder
    {
        return $query->whereIn('meal_session', [self::SESSION_ALL, $mealSession]);
    }

    /** @param Builder<self> $query @return Builder<self> */
    public function scopeAvailableForOrdering(Builder $query, string $mealSession): Builder
    {
        $query->where('active', true)->forMealSession($mealSession);
        if (! app()->environment(['local', 'testing'])) {
            $query->where('name', 'not like', '% · Demo');
        }

        return $query;
    }

    public function sessionLabel(): string
    {
        return self::SESSION_OPTIONS[$this->meal_session] ?? ucfirst($this->meal_session);
    }

    public function fingerprint(): string
    {
        // Gunakan nilai yang dilihat Mandor, bukan timestamp yang bisa sama dalam satu detik.
        $details = [$this->name, $this->contents, $this->unit_price, $this->meal_session];
        if ($this->photo_path !== null) {
            $details[] = $this->photo_path;
        }

        return hash('sha256', serialize($details));
    }

    /** @return array{service_date: ?string, meal_session: string} */
    public function slot(): array
    {
        return ['service_date' => $this->service_date?->toDateString(), 'meal_session' => $this->meal_session];
    }
}
