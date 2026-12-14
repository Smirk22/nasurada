# Share one database between the laptop and the PC (IETI SEVS)

## Why the two devices show different data

The **IETI SEVS** shortcut runs `ops\start-sevs.vbs`. That script always starts a
**local** PHP server that reads the **local** `database\database.sqlite` file.

So when you copy the project to a second device and run the same shortcut there,
each device starts its own server and uses its own database. They are two
separate systems:

- scans recorded on the laptop go into the laptop's `database.sqlite`;
- the PC reads its own `database.sqlite`, which has no scans.

Being offline is not the cause. The two devices are simply not using the same
database.

## The rule: one host, many clients

SQLite is a single file. Do **not** put it on a shared network folder (a path
such as `\\LAPTOP\share\database.sqlite`). SQLite over a network share can
corrupt data and cause "database is locked" errors.

Instead:

1. Pick **one** device to be the **host**. Only the host runs the PHP server and
   owns the `database.sqlite` file.
2. The other device is a **client**. It opens the host's address in a browser.
   It does not start its own server and does not use its own database.

Both devices then read and write the same data.

### Which device should be the host?

Use the device that receives the RFID scans (the one the gate controller posts
to, or the one the guard uses). That device must stay on while the system is in
use. The host also needs the latest code and the database that contains the real
data.

The existing network docs point the gate controller at `192.168.100.2:8000`
(see `arduino\gate-controller\README.md`), so in this setup the **laptop** is
normally the host.

## Setup

### On the host (e.g. laptop)

1. Keep using the normal **IETI SEVS** shortcut. It starts the server and the
   Laravel scheduler. The launcher now detects a server that is bound to `127.0.0.1` only and
   restarts it on `0.0.0.0`, so the PC can reach it.
2. Allow other devices to connect. Run `ops\allow-lan-access.bat` **as
   Administrator** once. This opens TCP port 8000 for devices on the same
   network.
3. Confirm the host is ready with **`ops\host-status.bat`**. It shows the
   host's IPv4 address, whether the server listens on `0.0.0.0:8000`, whether
   the firewall rule exists, and whether the host can reach its own server
   over the LAN address.
4. Keep the host turned on and awake (not asleep) while the client is in use.
5. After updating the code, apply database changes on the host:
   ```bat
   php artisan migrate --force
   ```
   The **IETI SEVS** launcher also runs this automatically each time it
   starts, so this is mainly needed right after copying new code while the
   server is already running.

> Tip: give the host a fixed IP (static IP or a DHCP reservation in the router).
> If the host's IP changes, update `ops\server-url.txt` on the client.

### On the client (e.g. PC)

1. Install nothing except a browser. The client does not need PHP/Composer/Node.
2. Open `ops\server-url.txt` and set the host address (base address only):
   ```text
   http://192.168.100.2:8000
   ```
   Replace `192.168.100.2` with the host's current LAN IP.
3. Test the connection with **`ops\check-server.bat`** before opening the app.
4. Run **`ops\connect-to-server.bat`** (or the **IETI SEVS (Connect to Host)**
   shortcut). It checks the host and opens the login page.
4. Do **not** run the normal **IETI SEVS** shortcut on the client. If you already
   started it, close the black "PHP Development Server" window.

Both devices now use the host's database. A scan on the laptop appears in the
guard dashboard on the laptop and in the superadmin dashboard on the PC.

## If you really need both devices to run their own app server

Use a real shared database server (MySQL/MariaDB or PostgreSQL) instead of
SQLite:

- install MySQL/MariaDB on one device;
- point both `.env` files at it (`DB_CONNECTION=mysql`, `DB_HOST=...`,
  `DB_DATABASE=...`, `DB_USERNAME=...`, `DB_PASSWORD=...`);
- use the same `APP_KEY` on both;
- migrate and copy the data once.

This is more work than the one-host setup and is only needed if both machines
must keep running the app independently. A shared SQLite file is not a safe
option.

## Which database am I looking at?

Only the **host's** `database\database.sqlite` contains the real data. The client
still has its own `database\database.sqlite` file from before it became a
client, but the app on the client never uses it. Opening that file in a SQLite
viewer and finding "missing" students/passes is expected - you are looking at a
different database.

To inspect the real data, open the host's file (on the laptop):

```text
C:\<project folder>\database\database.sqlite
```

Or run this on the host:

```bat
php artisan tinker --execute="dump(App\Models\StudentTemporaryPass::orderByDesc('id')->get(['id','student_id','student_name','removed_at'])->toArray());"
```

## Quick checks

On the host, count today's scans before and after a tap:

```bat
php artisan tinker --execute="dump(App\Models\EntryLog::whereDate('date', today())->count());"
```

The number must increase. Then open the host address on the client and confirm
the same tap appears in the Live Entry Feed.

If the client cannot connect, run **`ops\check-server.bat`** on the client. It
tests the configured address, and if that fails it scans the network for a
device with port 8000 open and updates `ops\server-url.txt` automatically.
To diagnose from the host side, run **`ops\host-status.bat`** on the host - it
shows the host's IP, whether the server is listening on `0.0.0.0:8000`, whether
the firewall rule exists, and whether the host can reach its own server over
the LAN address.

Manual checks, in this order:

1. `ping <host-ip>` from the client. A failed ping does not always mean the
   host is off - Windows devices may block pings. The check script tests the
   real server port as well.
2. Open `http://<host-ip>:8000/up` in the client's browser. It must return a
   small "OK" response.
3. Run `ops\allow-lan-access.bat` **as Administrator** on the host.
4. Confirm Windows classifies the network as **Private**, not Public.
5. Confirm both devices are on the **same** network: compare the `ipconfig`
   IPv4 addresses (they must share the first three numbers, e.g.
   `192.168.100.x`) and the same Default Gateway.
6. If the host's IP changed, update `ops\server-url.txt` on the client and run
   `ops\check-server.bat` again.

### "no such column" errors

If a page shows an error like `no such column: student_id`, the device is
running new code against an old database. On **that device**, double-click
**`ops\migrate-database.bat`**. It applies the database changes and then prints
`OK` or `MISSING` for every column the newest code needs.

You can also run the same steps by hand:

```bat
php artisan migrate --force
php ops\check-schema.php
```

Then refresh the page. Each device has its own SQLite file, so the host and the
client both need the migration after a code update. With the shared setup only
the host matters - the client always uses the host's database.

If `check-schema.php` still says `MISSING` after `migrate` says
"Nothing to migrate", the command was run in a different copy of the project
than the one the browser is using. Compare the **Project folder** line printed
by `migrate-database.bat` with the folder in the error message.
