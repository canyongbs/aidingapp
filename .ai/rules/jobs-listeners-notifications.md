# Queued work: stay under the SQS visibility timeout

**Globs:** `**/Jobs/**/*.php`, `**/Listeners/**/*.php`, `**/Notifications/**/*.php`

Every SQS queue uses a 20-minute (1200s) visibility timeout, and SQS ignores `retry_after`. A queued job, listener, or notification with a `$timeout` (or `#[Timeout]`) of 1200s or more is redelivered while it is still running, so with low `$tries` it is marked failed mid-run.

Keep timeouts at or below 1140s to leave a margin, and split longer work into smaller jobs instead of raising the timeout.
