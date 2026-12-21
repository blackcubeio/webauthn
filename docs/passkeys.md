# Passkeys

A passkey is a row of the `passkeys` table. The package gives the contract and the model, all but the owner: the
application decides who owns a passkey (a user, an administrator…) and the type of its identifier (bigint, uuid…).

| | |
|---|---|
| `Interfaces\PasskeyInterface` | the contract: what the ceremonies and the application call |
| `Models\AbstractPasskey` | the ActiveRecord: every column but the owner, `getById()`, the dates |
| `samples/Models/Passkey.php` | the model of the application: the owner on its `userId` column |
| `samples/Migrations/M000000000000CreatePasskeys.php` | the table |

## The table

| Column | Type | Content |
|---|---|---|
| `id` | string, primary key | the credential id, base64url |
| `name` | string | the name the user gave the key |
| `userId` | bigint | the owner: rename and retype it for the application |
| `type` | string | `public-key` |
| `attestationType` | string | `none` |
| `aaguid` | string(36), null | the model of the authenticator, `null` when it does not tell it |
| `credentialPublicKey` | text | the public key, COSE, base64url |
| `userHandle` | string | the identifier the authenticator keeps for the user, base64url |
| `counter` | integer, 0 | the signature counter, saved at each login |
| `transports` | string, `''` | the transports, separated by commas (`internal,hybrid`) |
| `active` | boolean, true | an inactive passkey does not sign in |
| `dateCreate`, `dateUpdate` | datetime | set by the model |

Indexes on `userId`, `userHandle` and `aaguid`. No foreign key in the sample: add the one from the owner column
towards the users table of the application. `aaguid` has none towards `passkeyDevices`: a passkey keeps the model its
authenticator announced, known to the registry or not yet.

## The model of the application

```php
namespace App\Models;

use Blackcube\Webauthn\Models\AbstractPasskey;
use Yiisoft\ActiveRecord\ActiveQueryInterface;

class Passkey extends AbstractPasskey
{
    protected int $userId;

    public static function queryByOwnerId(int|string $ownerId): ActiveQueryInterface
    {
        return static::query()
            ->andWhere([
                'userId' => $ownerId,
            ]);
    }

    public function getOwnerId(): int|string
    {
        return $this->userId;
    }

    public function setOwnerId(int|string $ownerId): void
    {
        $this->userId = (int) $ownerId;
    }
}
```

An application whose owners are administrators maps `administratorId` the same way; one whose identifiers are uuids
types the property as a string.

## Reading and removing

The ceremonies list and remove by owner (`queryPasskeys()`, `remove()`, see [ceremonies.md](ceremonies.md)). The
model answers the same queries:

```php
$passkeysQuery = Passkey::queryByOwnerId($userId)->andWhere([
    'active' => true,
]);
$passkey = Passkey::getById($credentialId);   // null when unknown
```

`remove()` checks the owner before deleting, the id of a passkey is not a secret, and compares strictly: give the owner
with the type of the model, the sample answers an `int` where a JWT claim is often a string.

Removed from the table, the key stays in the authenticator, but it signs nothing in any more.
