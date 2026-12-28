<?php

declare(strict_types=1);

namespace Hypervel\Passkeys;

use Hypervel\Database\Eloquent\Attributes\Appended;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Passkeys\Support\Aaguids;

use function is_string;

#[UseColumns(PasskeyColumns::class)]
class Passkey extends Model
{
    protected ?string $table = 'passkeys';

    /**
     * Get the user that owns the passkey.
     *
     * @return MorphTo<Model, $this>
     */
    public function user(): MorphTo
    {
        return $this->morphTo('user', 'user_type', 'user_id');
    }

    /**
     * Get the authenticator name based on the AAGUID.
     *
     * @return Attribute<null|string, never>
     */
    #[Appended]
    protected function authenticator(): Attribute
    {
        return Attribute::get(fn (): ?string => Aaguids::labelFor($this->resolvedAaguid() ?? ''));
    }

    /**
     * Get the light-mode authenticator icon (data URI) based on the AAGUID.
     *
     * Not included in serialization, since the icon data is much larger than the name.
     * A resource that returns passkeys reads it where a response needs it.
     *
     * @return Attribute<null|string, never>
     */
    protected function authenticatorIconLight(): Attribute
    {
        return Attribute::get(fn (): ?string => Aaguids::iconFor($this->resolvedAaguid() ?? '', 'light'));
    }

    /**
     * Get the dark-mode authenticator icon (data URI) based on the AAGUID.
     *
     * Not included in serialization, since the icon data is much larger than the name.
     * A resource that returns passkeys reads it where a response needs it.
     *
     * @return Attribute<null|string, never>
     */
    protected function authenticatorIconDark(): Attribute
    {
        return Attribute::get(fn (): ?string => Aaguids::iconFor($this->resolvedAaguid() ?? '', 'dark'));
    }

    /**
     * Get the AAGUID stored on the credential, ignoring the unknown sentinel.
     */
    protected function resolvedAaguid(): ?string
    {
        $credential = isset($this->attributes['credential']) ? $this->credential : null;
        $aaguid = $credential['aaguid'] ?? null;

        if (! is_string($aaguid) || $aaguid === Aaguids::unknown()) {
            return null;
        }

        return $aaguid;
    }
}
