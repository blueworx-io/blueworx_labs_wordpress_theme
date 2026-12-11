# Keeping the theme and the plugin in step

The BlueWorx Enhance theme and the Labs plugin are the same code under the same
names. blueworx.io runs the theme, so a feature that goes into the plugin only
never reaches it. This check stops that.

## What it compares

The feature list in `includes/features.php` (every key in
`blueworx_get_feature_definitions()`), and whether each key is on or off by
default. The plugin's list is read from its `main` branch on GitHub.

It fails, naming each feature, when:

- a feature is in the plugin and not in the theme;
- a feature is on by default in one and off in the other.

Work goes one way. Everything in the plugin must also be in the theme, but a
feature only in the theme is fine and never has to go back to the plugin.

The list is read the way PHP reads it, so comments and quotes of any kind,
and comment marks inside a feature's text, cannot hide a feature. An entry
it cannot read (a name that is not plain text) stops the check and is named.

## Deliberate differences

Write them in `feature-sync-allowed.json`, under `plugin_only` or
`different_default`, each with a plain reason. An entry that is no longer a
difference fails the check, so the list cannot go stale: take it out when the
theme catches up.

## Running it

```
npm run check:features
node scripts/check-feature-sync.mjs --plugin-file path/to/features.php
```

It needs no WordPress. Exit code 0 means in step, 1 means the lists differ, 2
means the plugin's list could not be read.

The same rules run in the Playwright suite (`tests/feature-sync.spec.js`),
against a saved copy of the plugin's list (`tests/fixtures/plugin-features.php`)
and against the real `main` branch. That last test is what fails a theme pull
request when the plugin has gained or lost a feature.

## What this does not compare

Only the feature list. A feature that exists in both but behaves differently
(Klaviyo, Connect Claude) is not caught here. When the plugin changes a
feature's behaviour, copy the change across in the same way.

## A separate job (needs a person to add it)

The suite already runs the check on every pull request. If it should also be its
own line in the pull request's checks, add this job to `.github/workflows/ci.yml`
(agents are not allowed to edit workflows):

```yaml
  feature-sync:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-node@v4
        with:
          node-version: 22
      - run: node scripts/check-feature-sync.mjs
```

The plugin's repo is public, so it needs no token. A matching check in the
plugin repo is a follow-up.
