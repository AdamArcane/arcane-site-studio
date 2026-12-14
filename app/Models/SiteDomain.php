<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $site_id
 * @property Site $site
 * @property string $hostname
 * @property string|null $claimed_hostname
 * @property string $status
 * @property string $token
 * @property string|null $provider_id
 * @property string|null $problem
 */
class SiteDomain extends Model
{
    /** Waiting for the owner's DNS records. */
    public const PENDING = 'pending';

    /** Ownership is proven and HTTPS is not working yet. */
    public const SECURING = 'securing';

    public const ACTIVE = 'active';

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
