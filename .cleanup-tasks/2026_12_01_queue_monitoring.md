---
title: Queue Monitoring
created: 2026-12-01
ready: true
---

## Feature Flags

- App\Features\QueueMonitoringFeature

## Temporary Migrations

- database/landlord/2026_12_01_223403_tmp_restart_queue_workers_after_queue_monitoring_activation.php

## Additional Cleanup

- Search for `TODO: Cleanup Task (queue-monitoring)` and follow the instructions at each site.
- Delete the Aiding App queue autoscaling deployment runbook from the devops repository, and point the `docker/devops` submodule at the commit that removes it.
