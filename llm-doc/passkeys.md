# webauthn — Passkeys

## PasskeyInterface

`Interfaces\PasskeyInterface extends ActiveRecordInterface` (`src/Interfaces/PasskeyInterface.php`).

| Member | Note |
|---|---|
| `static getById(string $id): ?static` | `:30`; get = executed, answers the record |
| `static queryByOwnerId(int\|string $ownerId): ActiveQueryInterface` | `:35`; query = not executed |
| `getOwnerId(): int\|string`, `setOwnerId(int\|string)` | `:37-39`; the application's column |
| get/set `Id`, `Name`, `Type`, `AttestationType`, `Aaguid` (`?string`), `CredentialPublicKey`, `UserHandle`, `Counter` (`int`), `Transports` (`string`) | one per column |
| `isActive()`, `setActive(bool)` | |
| `getDateCreate()`, `getDateUpdate(): ?DateTimeImmutable` | no setter: set by events |

## AbstractPasskey

`abstract class AbstractPasskey extends ActiveRecord implements PasskeyInterface`, `use EventsTrait` (`src/Models/AbstractPasskey.php:31-33`).

- Properties `protected`, defaults `name ''`, `type ''`, `attestationType ''`, `aaguid null`, `credentialPublicKey ''`, `userHandle ''`, `counter 0`, `transports ''`, `active true` (`:35-44`).
- Dates: `#[DefaultDateTimeOnInsert]` on `dateCreate`, `#[DefaultDateTimeOnInsert] #[SetDateTimeOnUpdate]` on `dateUpdate` (`:45-49`). On the PROPERTIES, not the class: `yiisoft/active-record` reads property attributes of the parent, not class attributes. A child that redeclares `dateCreate`/`dateUpdate` loses them.
- `getById()`: `static::query()->andWhere(['id' => $id])->one()`, `instanceof static` (`:51-64`).
- `tableName()`: `'{{%passkeys}}'` (`:66-69`).
- Abstract: `getOwnerId`, `setOwnerId`, `queryByOwnerId`, and the owner property.

## Sample model (samples/Models/Passkey.php)

`class Passkey extends AbstractPasskey`, `protected int $userId`, `queryByOwnerId` → `andWhere(['userId' => $ownerId])`, `setOwnerId` casts to `int` (`:24-44`). Other owners: `administratorId`, a uuid typed `string`.

## Sample table (samples/Migrations/M000000000000CreatePasskeys.php)

| Column | Definition |
|---|---|
| `id` | `string()->notNull()`, `PRIMARY KEY([[id]])` |
| `name` | `string()->notNull()` |
| `userId` | `bigint()->notNull()` — the owner, no foreign key in the sample |
| `type`, `attestationType` | `string()->notNull()` |
| `aaguid` | `string(36)`, nullable, no foreign key |
| `credentialPublicKey` | `text()->notNull()` |
| `userHandle` | `string()->notNull()` |
| `counter` | `integer()->notNull()->defaultValue(0)` |
| `transports` | `string()->notNull()->defaultValue('')` |
| `active` | `boolean()->notNull()->defaultValue(true)` |
| `dateCreate` / `dateUpdate` | `datetime()->notNull()` / `datetime()` |

Indexes `passkeys__userId_idx`, `passkeys__userHandle_idx`, `passkeys__aaguid_idx`. Not played by the package.

## Rules for the application

- Remove a passkey only after `getOwnerId()` equals the signed-in user (same type: the sample answers `int`): the id is not a secret.
- `active = false` refuses the login (`AbstractPasskeyMiddleware`, `src/Middlewares/AbstractPasskeyMiddleware.php:88`); deleting the row does too.
- Columns hold base64url without padding, as the JSON contract; `transports` joined by `,`.
