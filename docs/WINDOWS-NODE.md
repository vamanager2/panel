# Running a node on Windows

A Windows PC can be a VAManager 2.0 node. The installer sets up a small Linux system in WSL 2 and runs the same node
as on Linux inside it, as a Windows service. Game servers keep running while nobody is signed in.

## Requirements

- Windows 10 22H2 (build 19045) or Windows 11, 64-bit. Home and Pro both work.
- Virtualization turned on in the BIOS/UEFI (see below).
- 8 GB RAM or more (game servers use most of it), and 10 GB free disk plus room for the servers.
- An administrator account to install.
- Windows 11 22H2 or later is recommended: it supports WSL's mirrored networking, which direct connections and UDP
  games need (see [Networking](#networking-relay-or-direct)).

## Turning on virtualization

Setup checks this and stops with a message if it is off. To check yourself: Task Manager > Performance > CPU,
"Virtualization: Enabled".

To turn it on, restart into the BIOS/UEFI setup (usually Del, F2 or F10 while the PC starts, or Settings > System >
Recovery > Advanced startup > Restart now > Troubleshoot > Advanced options > UEFI Firmware Settings). The option is
called:

| CPU | Setting name |
|---|---|
| Intel | Intel Virtualization Technology, Intel VT-x, VMX |
| AMD | SVM Mode, AMD-V |

It is usually under Advanced, CPU Configuration, or Overclocking. Enable it, save and restart.

Setup installs WSL itself (`wsl --install --no-distribution`).
If Windows needs a restart for them, Setup continues after you sign in again.

## Installing

1. In the Panel: **Nodes > Add node > download the installer**. There are two editions:
   - `VAManager2-Node-Setup.exe` pairs with the hosted Panel.
   - `VAManager2-Node-Setup-SelfHosted.exe` asks for your Panel's address (see [EDITIONS.md](EDITIONS.md)).
2. Run it. The first start takes a few minutes while it creates the Linux system.
3. Setup shows the **pairing code**. Enter it on the Panel's Add node page.

Unattended install (for example over remote management):

```
VAManager2-Node-Setup-SelfHosted.exe /VERYSILENT /PANEL=https://panel.example.com
```

The pairing code is then in `%ProgramData%\VAManager2\pairing.txt` and on the status page.

## Using it

- **Tray icon**: shows Online/Offline, the relay, and the pairing code while unpaired (click to copy). It has *Open
  Panel* and *View logs*.
- **Status page**: http://127.0.0.1:8098/ on the node PC. Pairing code, relay, open ports and logs.
- **Upgrades**: run a newer installer. Pairing, settings and servers are kept.
- **Uninstall**: Settings > Apps > Installed apps > VAManager 2.0 Node. It asks whether to keep the game server data.

## Networking: relay or direct

Players need a way to reach the PC. Pick one under **Nodes > your node > Public address** in the Panel.

**Relay (recommended)**: playit.gg or your own Pangolin VPS (see [RELAY.md](RELAY.md)). Nothing to set up on the router,
works behind CGNAT and mobile internet, and works on Windows 10 for every game. Players connect to the relay's
address.

**Direct**: players connect to your public IP. You need a public IPv4 address (not CGNAT) and must forward the game
ports on your router to this PC. The node opens the ports in Windows Firewall itself.

| | Windows 11 22H2+ | Windows 10 |
|---|---|---|
| WSL networking | mirrored: the PC's own address | NAT: ports are forwarded with `netsh interface portproxy` |
| TCP games (Minecraft Java) | works | works |
| UDP games (Bedrock, voice chat mods) | works | does not work direct; use a relay |

Windows cannot forward UDP with portproxy, which is why UDP needs Windows 11 or a relay.

## Troubleshooting

Run these in PowerShell or Command Prompt (as administrator for the service commands).

| Check | Command |
|---|---|
| Is the service running? | `sc query VAManager2Node` |
| Start / stop it | `sc start VAManager2Node`, `sc stop VAManager2Node` |
| Does WSL work at all? | `wsl --status`, `wsl --version` |
| Node state, pairing code, relay | `"C:\Program Files\VAManager 2.0 Node\vamanager2-node-svc.exe" status`, or http://127.0.0.1:8098/ |
| Service log | `%ProgramData%\VAManager2\logs\service.log` |
| Node log | status page > Logs |
| Windows Event Log | Event Viewer > Windows Logs > Application, source `VAManager2Node` |
| Setup log | `%TEMP%\Setup Log *.txt` |

Common problems:

- **"Virtualization is off"**: see [Turning on virtualization](#turning-on-virtualization).
- **WSL errors in the service log**: update WSL with `wsl --update`, restart the PC, then `sc start VAManager2Node`.
  The service imports the Linux system again if it is missing.
- **The node is online but players cannot join**:
  - Relay: check the Relay line on the status page, and that the tunnel exists in your playit account.
  - Direct: check the router forwards the port to this PC's LAN address, and that the PC is not on CGNAT
    (your router's WAN address should match https://ifconfig.me). On Windows 10, UDP needs a relay.
- **"Relay: error"**: the status page shows the agent's error. A playit node that was unlinked needs linking again
  from the Panel.
- **Antivirus quarantined files**: allow `C:\Program Files\VAManager 2.0 Node` and `%ProgramData%\VAManager2`.
- **Pair with a different Panel**: uninstall without keeping the data, then install again.

The service runs as a hidden local account, `vamanager2svc`, because WSL does not work under the LocalSystem account.
WSL keeps its Linux systems per user, so `wsl -l -v` in your own account does not list `VAManager2`; use the status
page or `vamanager2-node-svc.exe status` instead.
It may only log on as a service; Setup gives it a new random password on every install. Uninstalling without keeping
data removes it.
