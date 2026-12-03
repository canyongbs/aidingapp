---
title: SES Events via SQS
created: 2026-12-03
ready: true
---

## Feature Flags

- App\Features\SesEventDeduplicationFeature

## Temporary Migrations

## Additional Cleanup

- Only once the HTTPS SNS subscription to the SES webhook has been removed in every environment: search for `TODO: Cleanup Task (ses-sqs)` and follow the instructions at each site.
- With the webhook route gone, also remove the `VerifyAwsSnsRequest` and `HandleAwsSnsRequest` middleware, which only that route uses.
