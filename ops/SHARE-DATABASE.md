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

1. Keep using the normal **IETI SEVS** shortcut. It starts the server.
2. Allow other devices to connect. Run `ops\allow-lan-access.bat` **as
   Administrator** once. This opens TCP port 8000 for devices on the same
   network.
3. Confirm the host's LAN IP. Open Command Prompt and run:
   ```bat
   ipconfig
   ```
   Use the IPv4 address on the same network as the other device
   (for example `192.168.100.2`).
4. Keep the host turned on and the IETI SEVS server running while the client is
   in use.
5. After updating the code, apply database changes on the host:
   ```bat
   php artisan migrate --force
   ```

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

## Quick checks

On the host, count today's scans before and after a tap:

```bat
php artisan tinker --execute="dump(App\Models\EntryLog::whereDate('date', today())->count());"
```

The number must increase. Then open the host address on the client and confirm
the same tap appears in the Live Entry Feed.

If the client cannot connect, run **`ops\check-server.bat`** on the client. It
says exactly which part failed (host off, port blocked, or server not running).
To diagnose from the host side, run **`ops\host-status.bat`** on the host - it
shows the host's IP, whether the server is listening on `0.0.0.0:8000`, and
whether the firewall rule exists.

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
