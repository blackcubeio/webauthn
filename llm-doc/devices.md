# webauthn — Devices

## Registry

`src/ExternalData/combined_aaguid.json`: `{"<aaguid>": {"name": string, "icon_light": data URI, "icon_dark": data URI}}`, 321 entries; light and dark icons: 38 SVG (`data:image/svg+xml;base64,`), 280 PNG (`data:image/png;base64,`), 3 without icon. Copied from the registry of `blackcube/dboard` (`src/ExternalData/combined_aaguid.json`, same bytes).

## RefreshDevicesCommand

`class RefreshDevicesCommand extends Symfony\Component\Console\Command\Command` (`src/Commands/RefreshDevicesCommand.php:37`), `#[AsCommand(name: 'webauthn:refreshDevices')]` (`:33-36`), argument `path` required (`:44-47`), registered in `config/console/params.php:13-19`.

| Step | Method | Line |
|---|---|---|
| create the directory if missing; fails with `<error>The directory … cannot be written</error>` and `ExitCode::UNSPECIFIED_ERROR` if it is not a writable directory | `execute()` | `:49-59` |
| delete files matching `ICON_FILE_PATTERN` (`<aaguid>_<light\|dark>.<svg\|png>`), nothing else | `cleanIcons()` | `:106-117` |
| read the registry (`JSON_THROW_ON_ERROR`) | `readRegistry()` | `:96-101` |
| decode each data URI (strict base64), write `<aaguid>_<variant>.<svg\|png>`, answer the file name or `null` | `writeIcon()` | `:122-144` |
| in one transaction: delete rows absent from the registry, insert or update the others | `saveDevices()` | `:151-187` |
| print `Icons removed: n, icons written: n` and `Devices saved: n, devices removed: n`; `ExitCode::OK` | `execute()` | `:75-77` |

`getPasskeyDeviceClass()` (`:88-91`) answers `PasskeyDevice::class`: the class created and queried.

## PasskeyDevice

`class PasskeyDevice extends ActiveRecord`, `use EventsTrait` (`src/Models/PasskeyDevice.php:28-30`): `aaguid`, `name`, `iconLight` (`?string`), `iconDark` (`?string`), dates by property attributes; `static getByAaguid(string): ?static` (`:42-55`); `tableName()` `'{{%passkeyDevices}}'` (`:57-60`).

## Sample table (samples/Migrations/M000000000001CreatePasskeyDevices.php)

`aaguid string(36) notNull PRIMARY KEY`, `name string notNull`, `iconLight string null`, `iconDark string null`, `dateCreate datetime notNull`, `dateUpdate datetime`.

## Display

`$passkey->getAaguid()` → `PasskeyDevice::getByAaguid()` → `getName()`, `getIconLight()`/`getIconDark()` = file names in the directory given to the command; the application builds the URL or reads the file. Unknown AAGUID: no device, the passkey still signs in.

## Tests (tests/Unit/RefreshDevicesCest.php, 3 tests)

Run into `tests/_output/passkeyDevices`: 321 rows, 636 icon files, each identical to the bytes of the registry, `null` where the registry has none; a row and an icon absent from the registry are removed, `notes.txt` is kept, the output says `devices removed: 1`; a path that is a file fails.
