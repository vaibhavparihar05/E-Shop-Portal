# Contributing

Thanks for your interest in E-Shop Portal.

- Open an issue first for larger changes.
- Keep pull requests focused; CI (PHP lint + PHPUnit) must pass before merge.
- Never commit real credentials or a real `.env` file; demo accounts are for local use only.
- Follow the existing structure: controllers stay thin, SQL lives in repositories,
  pure logic goes in services with unit tests.
