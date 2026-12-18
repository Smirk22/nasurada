# IETI SEVS menu shortcut

Double-click **`IETI SEVS.lnk`** in the project folder to open one menu for
all everyday actions. The shortcut runs `ops\sevs-menu.vbs`, which opens
`ops\sevs-menu.ps1` without a console window. Every button calls the existing
scripts in `ops\`; nothing was removed.

| Menu button | Calls |
|---|---|
| Start IETI SEVS on this PC (Host) | `start-sevs.vbs` (also starts `serial-bridge.ps1` if the checkbox is ticked and an Arduino is detected) |
| Connect to Host (Client PC) | `connect-to-server.vbs` |
| Start RFID Gate Bridge only | `serial-bridge.ps1` in its own console |
| Host status check | `host-status.bat` |
| Find / check server | `check-server.bat` |
| Backup database now | `backup-sevs.bat` / `php artisan backup:run` |
| Update database (migrate) | `migrate-database.bat` |
| Allow LAN access (firewall) | `allow-lan-access.bat` (Administrator prompt) |
| Install daily backup task | `install-backup-task.bat` (Administrator prompt) |

The old **IETI SEVS (Connect to Host)** shortcut still works; its action is
also in this menu.

## From a terminal

Run one action without opening the window:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File ops\sevs-menu.ps1 -Action HostStatus
powershell -NoProfile -ExecutionPolicy Bypass -File ops\sevs-menu.ps1 -Action Host -NoBridge
```

`-Action` accepts: `Menu`, `Host`, `ConnectHost`, `BridgeOnly`, `HostStatus`,
`CheckServer`, `BackupNow`, `UpdateDatabase`, `AllowLan`, `InstallBackupTask`.
