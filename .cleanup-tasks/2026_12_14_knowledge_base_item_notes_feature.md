---
title: Knowledge Base Item Notes Feature
created: 2026-12-14
ready: true
---

## Feature Flags

- App\Features\KnowledgeBaseItemNotesFeature

## Temporary Migrations

- app-modules/knowledge-base/database/migrations/2026_12_14_111102_tmp_backfill_knowledge_base_item_notes.php

## Additional Cleanup

- Add a migration that drops `knowledge_base_articles.notes`, with a `down()` that re-adds it as a nullable `longText`. Do this only after the backfill has run in every environment, and after checking that no article has non-blank `notes` text without a matching note (an article saved while the backfill was running can hold text the backfill missed). Copy any such text into a note first.
- Search for `TODO: Cleanup Task (knowledge-base-item-notes)` and follow the instructions at each site.

<!--
Only list cleanup that has no home in code. Do NOT restate obvious feature-flag
removals (keep the active path, drop the inactive path), and do NOT include file
paths or line numbers. For non-obvious changes, put a `TODO: Cleanup Task (<tag>)`
comment at the change site and reference the tag here — e.g.
"Search for `TODO: Cleanup Task (some-feature)`".
-->
