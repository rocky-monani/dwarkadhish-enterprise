<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Retailer extends Model
{
    use SoftDeletes;

    protected $fillable = ['name'];

    public function setNameAttribute($value): void
    {
        $this->attributes['name'] = mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) $value)), 'UTF-8');
    }

    /**
     * Find or create a retailer by name; restores if soft-deleted. Returns [Retailer, bool $wasCreated].
     */
    public static function ensureExists(string $rawName): array
    {
        $clean = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $rawName)), 'UTF-8');
        $existing = static::withTrashed()->where('name', $clean)->first();
        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
                return [$existing, true];
            }
            return [$existing, false];
        }
        return [static::create(['name' => $clean]), true];
    }
}
