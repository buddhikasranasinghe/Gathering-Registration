<?php

declare(strict_types=1);

namespace App\Operations\Entities;

use App\Audit\Concerns\AuditsActivity;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'contact_name', 'phone', 'notes'])]
#[UseFactory(VendorFactory::class)]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use AuditsActivity, HasFactory;

    /**
     * Activities supplied by this vendor.
     *
     * @return HasMany<Activity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }
}
