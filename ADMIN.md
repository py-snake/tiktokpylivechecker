# TikTok Live API – Admin dokumentáció

Alap URL: `http://your-domain.com/tiktok.php`

---

## Fájlok

| Fájl | Leírás |
|---|---|
| `tiktok.php` | PHP API |
| `config.php` | Titkos konfiguráció (gitignored) |
| `config.example.php` | Konfig sablon |
| `tiktok_db.json` | JSON adatbázis, automatikusan jön létre az első kérésnél |
| `.htaccess` | Védi a JSON fájlt közvetlen webes elérés ellen |
| `api.py` | Python poller |
| `config.py` | Titkos konfiguráció (gitignored) |
| `config.example.py` | Konfig sablon |
| `api_orig.py` | Eredeti válaszformátum referencia (erre épülnek a kliensek) |

---

## Telepítés

### PHP (webszerver)

```
1. config.example.php → config.php, töltsd ki a tokent
2. Töltsd fel: tiktok.php, config.php, .htaccess
3. A tiktok_db.json automatikusan létrejön az első kérésnél
```

### Python (saját gép / szerver)

```bash
cp config.example.py config.py
# szerkeszd a config.py-t
python3 api.py
```

---

## Konfiguráció

### config.php

| Konstans | Leírás |
|---|---|
| `MASTER_TOKEN` | Admin és Python műveletek tokenje – egyezzen a `config.py`-ban lévővel |

### tiktok.php (belső konstansok)

| Konstans | Alapérték | Leírás |
|---|---|---|
| `STALE_THRESHOLD` | `120` mp | Ennyi idő után a user státusza elavult, a `status` endpoint hibát ad |
| `HEARTBEAT_THRESHOLD` | `60` mp | Ennyi idő után a Python `unavailable` |
| `RATE_LIMIT_MAX` | `15` | Max kérés száma az időablakon belül |
| `RATE_LIMIT_WINDOW` | `30` mp | Rate limit időablak |
| `TOKEN_LENGTH` | `32` | Generált user tokenek hossza |

### config.py

| Konstans | Leírás |
|---|---|
| `PHP_ENDPOINT` | PHP API teljes URL-je |
| `MASTER_TOKEN` | Egyezzen a `config.php`-ban lévővel |
| `POLL_DELAY` | Várakozás egyes userek lekérdezése között (mp) |
| `PROXY_PHP` | Fix proxy minden PHP felé irányuló kéréshez |
| `PROXIES` | Rotáló proxyk TikTok felé |

---

## Python indítása

```bash
python3 api.py
```

A Python induláskor elindít egy heartbeat háttérfeladatot (30 mp-enként), majd folyamatosan rotálva kérdezi le a figyelt usereket.

**`last_seen` frissül:** `update_status` és `heartbeat` hívásakor – kizárólag Python hívja ezeket, ezért pontosan tükrözi a poller állapotát.

**Lekérdezési frekvencia userenként:**

| Figyelt userek | Frissítés/user |
|---|---|
| 1 | ~7 mp |
| 4 | ~28 mp |
| 6 | ~42 mp |
| 10 | ~70 mp |

**Konzol log példa:**
```
20260518194256 TikTokLive poller started.
20260518194257 watch list refreshed: ['streamer1', 'streamer2']
20260518194258 checking @streamer1 via http://proxy1:8888 ... {'live': True, 'error': None}
20260518194304 checking @streamer2 via http://proxy1:9999 ... {'live': False, 'error': None}
20260518194310 watch list refreshed: ['streamer1', 'streamer2']
```

---

## Token kezelés

### Token létrehozása

```
?action=create_token&token=MASTER_TOKEN
```

**Példa:**
```
/tiktok.php?action=create_token&token=your-master-token
```

**Válasz:**
```json
{
    "ok": true,
    "token": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6"
}
```

Ezt a tokent add át a felhasználónak. Egyszer jelenik meg, utána csak `list_tokens`-szel látható.

### Token törlése

```
?action=delete_token&del_token=TOKEN&token=MASTER_TOKEN
```

**Példa:**
```
/tiktok.php?action=delete_token&del_token=a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6&token=your-master-token
```

**Válasz:**
```json
{
    "ok": true
}
```

### Tokenek listázása

```
?action=list_tokens&token=MASTER_TOKEN
```

**Válasz:**
```json
{
    "tokens": {
        "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6": {
            "created_at": 1779124218
        }
    }
}
```

---

## Figyelt userek listázása

```
?action=list_users&token=MASTER_TOKEN
```

**Válasz:**
```json
{
    "python": {
        "status": "available",
        "last_seen": 1779124218,
        "last_seen_seconds_ago": 8
    },
    "users": {
        "streamer1": {
            "live": true,
            "error": null,
            "updated_at": 1779124218,
            "updated_at_display": "20260518191159"
        }
    }
}
```

User token is elfogadott ennél az endpointnál.

---

## Python állapot (publikus, token nélkül)

```
?action=health
```

**Python fut:**
```json
{
    "python": {
        "status": "available",
        "last_seen": 1779124218,
        "last_seen_seconds_ago": 8
    }
}
```

**Python leállt:**
```json
{
    "python": {
        "status": "unavailable",
        "last_seen": 1779120000,
        "last_seen_seconds_ago": 4218
    }
}
```

**Python még soha nem futott:**
```json
{
    "python": {
        "status": "unavailable",
        "last_seen": 0,
        "last_seen_seconds_ago": null
    }
}
```

---

## Adatbázis struktúra (tiktok_db.json)

```json
{
    "users": {
        "streamer1": {
            "live": true,
            "error": null,
            "updated_at": 1779124218
        }
    },
    "tokens": {
        "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6": {
            "created_at": 1779124218
        }
    },
    "rate_limits": {
        "1.2.3.4": {
            "count": 3,
            "window_start": 1779124200
        }
    },
    "python": {
        "last_seen": 1779124218
    }
}
```

A `rate_limits` bejegyzések automatikusan törlődnek 30 mp után.

---

## Hibakódok

| HTTP | Üzenet | Ok |
|---|---|---|
| 400 | `Missing user parameter` | Hiányzó `user` paraméter |
| 400 | `Missing del_token parameter` | Hiányzó `del_token` paraméter |
| 401 | `Unauthorized` | Hibás vagy hiányzó token |
| 404 | `User not in watch list` | `update_status` olyan userre hívva aki nincs a listán |
| 404 | `Token not found` | Törlendő token nem létezik |
| 404 | `Unknown action` | Ismeretlen `action` paraméter |
| 429 | `Rate limit exceeded` | IP túllépte a limitet |