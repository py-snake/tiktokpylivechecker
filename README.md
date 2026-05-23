# TikTokPyLive

TikTok live stream status API. A Python poller continuously checks watched TikTok users via the TikTokLive library and pushes results to a PHP backend. Clients query the PHP API to get live status.

## Architecture

```
Python poller  ──(proxy)──►  TikTok
     │
     └──(proxy)──►  PHP API  ◄──  Clients
                       │
                  tiktok_db.json
```

- **Python** – polls watched users via rotating proxies, pushes status to PHP
- **PHP** – stores state in a local JSON file, serves clients with rate limiting and token auth
- **Proxies** – all outgoing traffic goes through configurable HTTP proxies

## Requirements

**PHP** (shared hosting compatible)
- PHP 7.4+
- Apache with `.htaccess` support

**Python**
- Python 3.10+
- `TikTokLive`
- `httpx`

```bash
pip install TikTokLive httpx
```

## Setup

### PHP

```bash
cp config.example.php config.php
# edit config.php – set MASTER_TOKEN
```

Upload to web server: `tiktok.php`, `config.php`, `.htaccess`

### Python

```bash
cp config.example.py config.py
# edit config.py – set PHP_ENDPOINT, MASTER_TOKEN, proxies
python3 api.py
```

## API

Base URL: `http://your-domain.com/tiktok.php`

All requests are GET.

| Endpoint | Auth | Description |
|---|---|---|
| `?action=status&user=USERNAME` | none | Get live status for a user |
| `?action=list_users&token=TOKEN` | user/master | List watched users with status |
| `?action=add_user&user=USERNAME&token=TOKEN` | user/master | Add user to watch list |
| `?action=remove_user&user=USERNAME&token=TOKEN` | user/master | Remove user from watch list |
| `?action=health` | none | Python poller availability |

**Status response:**
```json
{"live": true, "error": null}
```

See [DOCS.md](DOCS.md) for full user documentation and [ADMIN.md](ADMIN.md) for admin/setup documentation.

## Configuration

All sensitive values live in `config.php` and `config.py` — both are gitignored. Copy the `.example` files to get started.

| Value | Description |
|---|---|
| `MASTER_TOKEN` | Admin token – must match in both config files |
| `PROXY_PHP` | Proxy used for PHP-bound requests |
| `PROXIES` | Rotating proxy list for TikTok requests |

## Security notes

- `tiktok_db.json` is protected from direct web access via `.htaccess`
- Tokens are 32-character cryptographically random strings
- `MASTER_TOKEN` comparison uses `hash_equals` to prevent timing attacks
- Rate limiting: 15 requests / 30 seconds per IP on the public `status` endpoint
- Tokens are passed as GET parameters – use HTTPS in production

## License

MIT