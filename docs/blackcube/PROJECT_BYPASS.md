# PROJECT_BYPASS — blackcube/webauthn

Checker findings acted by Philippe. One line per entry:
`<file> - <lineStart> - <linesCount> - <reason>`.

- tests/Support/MysqlHelper.php - 36 - 6 - package tests: the test connection is read from the .env file, a package has no AppEnvironment
