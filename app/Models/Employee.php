<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;

class Employee extends Model
{
    use HasFactory, SoftDeletes, HasUuids;

    protected $fillable = [
        'uuid',
        'member_id',
        'employee_id',
        'alternate_number',
        'aadhaar_number',
        'pan_number',
    ];

    protected $appends = [
        'profile_photo_url',
    ];

    protected ?string $cachedMemberImage = null;
    protected bool $hasCachedMemberImage = false;

    public function setCachedMemberImage(?string $image): void
    {
        $this->cachedMemberImage = $image;
        $this->hasCachedMemberImage = true;
    }

    public function uniqueIds()
    {
        return ['uuid'];
    }

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    protected static function booted(): void
    {
        static::creating(function ($v) {
            if (empty($v->employee_id)) {
                $v->employee_id = static::generateEmployeeId();
            }
        });
    }

    public static function generateEmployeeId(): string
    {
        $prefix = 'EMP-';
        do {
            $random = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $employeeId = $prefix . $random;
        } while (static::withTrashed()->where('employee_id', $employeeId)->exists());

        return $employeeId;
    }

    /**
     * Get profile photo from the related Member
     */
    public function profilePhotoUrl(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->hasCachedMemberImage) {
                    $image = $this->cachedMemberImage;
                } elseif ($this->relationLoaded('member')) {
                    $image = $this->member?->image;
                } elseif ($this->member_id) {
                    $image = Member::where('id', $this->member_id)->value('image');
                } else {
                    $image = null;
                }

                $base = Member::resolvePublicBaseUrl();
                if (!empty($image)) {
                    if (filter_var($image, FILTER_VALIDATE_URL)) {
                        return $image;
                    }
                    $cleanPath = ltrim((string) $image, '/');
                    if (str_starts_with($cleanPath, 'storage/')) {
                        $cleanPath = substr($cleanPath, 8);
                    }
                    return $base . '/storage/' . $cleanPath;
                }

                return $base . '/images/profileimg.png';
            }
        );
    }
}