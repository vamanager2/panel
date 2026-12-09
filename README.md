<p align="center">
  <img alt="VAManager 2.0" src=".github/assets/icon.svg" height="96" style="image-rendering: pixelated">
</p>

# VAManager 2.0 Panel

VAManager 2.0 is a self-hosted game server manager with a Minecraft-menu look. It is built for nodes that run at
home behind NAT: nodes only make outbound connections, are added with a pairing code, and get public game addresses
through a relay, so nobody has to forward ports.

This repository is the Panel (Laravel + React). The node daemon lives in
[vamanager2/wings](https://github.com/vamanager2/wings) and ships as `vamanager2-node`.

- Hosted instance: https://manager.shiftytech.dev
- Self-hosting: see [docs/INSTALL.md](docs/INSTALL.md)

## Relationship to Pterodactyl

VAManager 2.0 is a fork of [Pterodactyl](https://github.com/pterodactyl/panel) 1.x (MIT). It is not affiliated with or
endorsed by Pterodactyl. Pterodactyl® is a registered trademark of its owners. See [NOTICE](NOTICE) and
[LICENSE.md](LICENSE.md).

Upstream eggs stay compatible, and upstream 1.x releases are merged in regularly (see
[docs/UPSTREAM.md](docs/UPSTREAM.md)).

## License

MIT. The original Pterodactyl copyright notice is kept in [LICENSE.md](LICENSE.md).
