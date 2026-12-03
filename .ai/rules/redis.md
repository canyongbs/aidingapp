# Redis: one cluster, one database

**Globs:** `app/**`, `app-modules/**`, `config/**`, `routes/**`, `docker/**`

Every Redis connection targets one cluster: ElastiCache Serverless in staging and production, and a local 3-node cluster in development and CI. Cluster mode only has database 0 and rejects `SELECT`, so never give a Redis connection a database index.

- **Keep multi-key operations within one hash slot.** Keys used together in one command, pipeline, transaction or Lua script must share a `{hash tag}`, or the cluster rejects them with `CROSSSLOT`. The cache prefixes (`{aidingapp_landlord_cache}` and each tenant's `{…}` prefix from `PrefixCacheTask`) and cache tags (for example `{contacts}`) already do this; follow the same pattern for new keys.
- **Never flush a Redis cache store.** `FLUSHDB`/`FLUSHALL` wipe every key in the cluster, including sessions and every tenant's cache. Never call `Cache::flush()` / `Cache::store(...)->flush()` or run `cache:clear` in deployed environments. Invalidate with `Cache::forget()` or `Cache::tags([...])->flush()` instead.
- **Keyless commands need routing.** A cluster client has no cluster-wide target for commands such as `PING`, so route them by a key (as Spatie's `RedisCheck` does) rather than calling them bare.
