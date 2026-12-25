<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Passport\Client;
use Hypervel\Passport\Database\Factories\ClientSessionFactory;
use Hypervel\Passport\Passport;

#[UseColumns(ClientSessionColumns::class)]
#[UseFactory(ClientSessionFactory::class)]
class ClientSession extends Model
{
    protected ?string $table = 'oidc_client_sessions';

    /**
     * Get the relying party, allowing its configured connection to differ from credentials.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        $client = Passport::client();

        return $this->newBelongsTo($client->newQuery(), $this, 'client_id', $client->getKeyName(), 'client');
    }

    /**
     * Keep participation on the credential connection for atomic authorization and redemption.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
