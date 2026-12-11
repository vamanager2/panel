# Running a node on Windows

A Windows PC can be a VAManager 2.0 node. The node runs as a Windows service. Each game server runs as an ordinary
Windows program under its own hidden, restricted account. There is no WSL, no Docker and no virtual machine, so it
works on Windows Home and needs no BIOS changes or restarts. Game servers keep running while nobody is signed in.

## Requirements

- Windows 10 version 1809 or later, or Windows 11, 64-bit. Home, Pro and Server editions all work.
- 8 GB RAM or more (game servers use most of it), and 10 GB of free disk space plus room for the servers.
- An administrator account to install.

Java is not needed beforehand. The node downloads the Eclipse Temurin runtime each server needs, and keeps it in
`%ProgramData%\VAManager2\data\runtimes`.

## What runs on Windows

Eggs with a *Windows node installer* (under Admin > Nests > egg) run on Windows nodes. The node installs these
servers itself, from the official sources, and checks every download against its published checksum:

| Type | Source |
|---|---|
| Paper, Velocity | PaperMC |
| Purpur | PurpurMC |
| Fabric | FabricMC |
| Forge, NeoForge | their Maven repositories (the official installer runs as the server's account) |
| Vanilla | Mojang |
| Bedrock | minecraft.net (the Windows build of the Bedrock Dedicated Server) |

The Panel does not offer other eggs for Windows nodes, because they rely on a Linux install script. **Quick create**
on the node's page shows only the types above.

## Installing

1. In the Panel: **Nodes > Add node > download the installer**. There are two editions:
   - `VAManager2-Node-Setup.exe` pairs with the hosted Panel.
   - `VAManager2-Node-Setup-SelfHosted.exe` asks for your Panel's address (see [EDITIONS.md](EDITIONS.md)).
2. Run it. Setup downloads the relay agents (playit.gg, Pangolin) and starts the node, which takes a few seconds.
3. Setup shows the **pairing code**. Enter it on the Panel's Add node page.

Unattended install (for example over remote management):

```
VAManager2-Node-Setup-SelfHosted.exe /VERYSILENT /PANEL=https://panel.example.com
```

The pairing code is then in `%ProgramData%\VAManager2\pairing.txt` and on the status page.

## Using it

- **Tray icon**: shows Online/Offline, the relay, and the pairing code while unpaired (click to copy). It has *Open
  Panel* and *View logs*.
- **Status page**: http://127.0.0.1:8098/ on the node PC. Shows the pairing code, the relay and the logs. Before a
  self-hosted node knows its Panel, the page also has *Open Setup*.
- **Upgrades**: run a newer installer. Pairing, settings and servers are kept.
- **Uninstall**: Settings > Apps > Installed apps > VAManager 2.0 Node. It asks whether to keep the game server data.
  - Keeping the data leaves the servers in `%ProgramData%\VAManager2`, so installing again brings them back.
  - Deleting it also removes the servers' accounts.

## Upgrading from a WSL-based node

Earlier 2.0 builds ran the node in a WSL 2 distro. Installing this version over one moves it across automatically:

1. Setup stops the node in the distro and turns it off for good, so the two never run at once.
2. It copies the node's identity, settings and every server's files to `%ProgramData%\VAManager2`.
3. The Panel then sees the same node, now reporting Windows as its system.

This can take a while for large servers. If something goes wrong, Setup stops with an error. The servers are still
in the distro, so run Setup again to retry; `%ProgramData%\VAManager2\logs\setup.log` says what failed.

After the move:

- **Bedrock servers** installed on Linux have the Linux server program. Use *Reinstall* on the server in the Panel.
  Worlds and settings are kept.
- **The old distro** stays in `%ProgramData%\VAManager2\distro` as a backup. Delete the folder once you are happy
  with the move. Uninstalling without keeping data deletes it too.

## Networking: relay or direct

Players need a way to reach the PC. Pick one under **Nodes > your node > Public address** in the Panel.

**Relay (recommended)**: playit.gg or your own Pangolin VPS (see [RELAY.md](RELAY.md)). Nothing needs setting up on
the router, and it works behind CGNAT and on mobile internet. Players connect to the relay's address.

**Direct**: players connect to your public IP. You need a public IPv4 address (not CGNAT) and must forward the game
ports on your router to this PC. The node opens its servers' ports (TCP and UDP) in Windows Firewall itself, and
closes them again when a server is deleted or a relay is chosen.

## Troubleshooting

Run these in PowerShell or Command Prompt (as administrator for the service commands).

| Check | Command |
|---|---|
| Is the service running? | `sc query VAManager2Node` |
| Start / stop it | `sc start VAManager2Node`, `sc stop VAManager2Node` |
| Node state, pairing code, relay | `"C:\Program Files\VAManager 2.0 Node\vamanager2-node-svc.exe" status`, or http://127.0.0.1:8098/ |
| Service log | `%ProgramData%\VAManager2\logs\service.log` |
| Node log | `%ProgramData%\VAManager2\logs\vamanager2-node.log`, or the status page > Logs |
| What the node printed when it last stopped | `%ProgramData%\VAManager2\logs\node-console.log` |
| Setup and uninstall | `%ProgramData%\VAManager2\logs\setup.log`, and `%TEMP%\Setup Log *.txt` |
| Windows Event Log | Event Viewer > Windows Logs > Application, source `VAManager2Node` |

`%ProgramData%\VAManager2` is readable only by administrators and SYSTEM. Open it from an administrator account.

Common problems:

- **The node keeps restarting**: the service starts it again whenever it stops, waiting longer each time. The reason
  is at the end of `node-console.log` and the node log.
- **The node is online but players cannot join**:
  - Relay: check the Relay line on the status page, and that the tunnel exists in your playit account.
  - Direct: check that the router forwards the port to this PC's LAN address, and that the PC is not on CGNAT (your
    router's WAN address should match https://ifconfig.me).
- **"Relay agent not installed"**: Setup could not download the agents, for example because the PC was offline. The
  service tries again every hour, or run `vamanager2-node-svc.exe fetch-agents` as administrator.
- **A server will not start after a type change**: only the types in [What runs on Windows](#what-runs-on-windows)
  install on Windows. The Panel refuses the others.
- **Antivirus quarantined files**: allow `C:\Program Files\VAManager 2.0 Node` and `%ProgramData%\VAManager2`.
- **Pair with a different Panel**: uninstall without keeping the data, then install again.

## How servers are kept apart

- **Accounts**: each server runs under a hidden local account named `vam2-` plus the start of the server's ID.
  - The account may not sign in interactively or over the network.
  - It can change only its own server's files and read the Java runtimes; nothing else of the node.
  - Its password is new on every start and is never stored.
- **Limits**: a job object holds each server to its memory and CPU limits and ends everything it started when it
  stops.
- **Shutdown**: when Windows shuts down, the service stops the servers first so they save their worlds. Windows waits
  up to three minutes for this.
