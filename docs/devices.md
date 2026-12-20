# Devices

The authenticator announces its model at enrolment: the AAGUID, stored in `passkeys.aaguid`. The community registry of
AAGUIDs gives the name and the icons of each model; the package ships it in `src/ExternalData/combined_aaguid.json`
(321 models). The command `webauthn:refreshDevices` turns it into files and rows the application can serve.

## The command

```bash
./yii webauthn:refreshDevices /path/to/icons
```

The argument is the directory where the icons are written; it is created when missing. A path that is a file, or a
directory that cannot be written, fails with a message.

1. removes, in the directory, the files named `<aaguid>_<light|dark>.<svg|png>`, and only them: the other files stay;
2. writes the icons of the registry under these names, SVG or PNG as the registry gives them (636 files);
3. saves the models in `passkeyDevices`, in one transaction, and removes the ones gone from the registry.

Run it after the migration, and again when the package brings a new registry. The directory is the application's
choice: a public directory served as it is, or a storage the application reads from.

## The table

| Column | Type | Content |
|---|---|---|
| `aaguid` | string(36), primary key | the model |
| `name` | string | its name, as the registry gives it |
| `iconLight`, `iconDark` | string, null | the file written in the directory, `null` when the registry has no icon |
| `dateCreate`, `dateUpdate` | datetime | set by the model |

`samples/Migrations/M000000000001CreatePasskeyDevices.php` creates it.

## Showing the model of a passkey

```php
$passkeyDevice = null;
if ($passkey->getAaguid() !== null) {
    $passkeyDevice = PasskeyDevice::getByAaguid($passkey->getAaguid());
}
$deviceName = $passkeyDevice?->getName();
$deviceIconLight = $passkeyDevice?->getIconLight();   // a file name in the directory given to the command
```

An AAGUID unknown to the registry is no error: the passkey works, its model has no name. A model added to the
registry later names the passkeys already enrolled, since the AAGUID is resolved when it is shown.

## Another model class

`RefreshDevicesCommand::getPasskeyDeviceClass()` answers `PasskeyDevice::class`. An application with its own class
(another table name, more columns) extends `PasskeyDevice`, extends the command to answer its class, and registers
its command under `webauthn:refreshDevices` in `config/console/params.php`.
