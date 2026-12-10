# Merging upstream Pterodactyl releases

VAManager 2.0 follows Pterodactyl 1.x: the Panel tracks [pterodactyl/panel](https://github.com/pterodactyl/panel)
(1.x releases, branch `1.0-develop`) and the node tracks [pterodactyl/wings](https://github.com/pterodactyl/wings)
(1.x releases, branch `develop`). Upstream fixes, especially security fixes, are merged into `vamanager2/main` in both
repositories. Pterodactyl 2.x is a different code base and is not merged.

## One-time setup

```sh
git remote add upstream https://github.com/pterodactyl/panel.git    # wings: pterodactyl/wings.git
git config remote.upstream.tagOpt --no-tags
```

`--no-tags` matters: upstream uses the same tag names as our releases (`v2.0.0` and the 2.x betas), so fetching its
tags would clash with ours. Fetch the one release tag you merge, by its full name, as below.

## Merging a release

Example: upstream Panel v1.15.4.

```sh
git checkout vamanager2/main && git pull
git checkout -b upstream/v1.15.4
git fetch upstream refs/tags/v1.15.4
git merge --no-ff FETCH_HEAD -m "Merge upstream Pterodactyl v1.15.4"
```

Read the upstream changelog first (`CHANGELOG.md` in the release, and the GitHub release notes): security fixes and
database migrations are what to look out for.

### Where conflicts usually are

| Area | Keep |
|---|---|
| Branding: `resources/scripts/` styling, `resources/views/`, `public/` icons, `resources/lang/` strings | ours, then re-apply upstream's logic changes by hand |
| `routes/*.php`, `app/Providers/RouteServiceProvider.php` | both: our routes (pairing, gateway, invites, Minecraft, installer downloads) must stay, and `/install-node.sh` and `/download/*` must stay registered before the web routes |
| `.github/workflows/` | ours (VAManager release and image jobs) |
| `Dockerfile`, `.github/docker/` | ours for the gateway routing in `entrypoint.sh`; take upstream's PHP/Node version bumps |
| `config/app.php` `version` | ours (`canary` on the branch; the release job sets it) |
| `composer.lock`, `yarn.lock` | take upstream's, then `composer update --lock` / `yarn install` so our extra packages are still locked |
| wings `router/router.go`, `config/config.go` | both: our tunnel, pairing, relay and Minecraft routes and settings must stay |
| wings `go.mod`/`go.sum` | upstream's versions, then `go mod tidy` |

Search for leftovers before committing: `git grep -n '<<<<<<<\|>>>>>>>'`.

### Check, then merge

Panel:

```sh
composer install && yarn install
yarn tsc && yarn lint && yarn test
php artisan migrate --env=testing --force
vendor/bin/phpunit tests/Unit && vendor/bin/phpunit tests/Integration
tests/installer/linux-installer-test.sh
```

Wings:

```sh
go vet ./... && go test -race ./...
```

Then try the result on a test stack: log in, open a server console, upload a file, pair a node. Merge and push:

```sh
git checkout vamanager2/main
git merge --no-ff upstream/v1.15.4
git push origin vamanager2/main
```

Release as usual (see the wings `installer/README.md` and the Panel's release workflow) with our own version
number, for example `v2.0.1`.

## Eggs

Upstream eggs stay compatible: VAManager does not change the egg format. New eggs from upstream (the
`database/Seeders/eggs/` folder) come in with the merge and are installed by `php artisan migrate --seed`, which the
Panel's container runs on start. The Minecraft page appears for every egg with the `eula` feature.

## What not to merge

- Upstream's own release automation (the CDN manifest dispatch, `Pterodactyl CI` commits): ours replaces it.
- Pterodactyl branding and links to pterodactyl.io in the UI. Keep the license notices in `LICENSE.md` and `NOTICE`.
