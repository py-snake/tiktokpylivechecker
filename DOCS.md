# TikTok Live API – Felhasználói dokumentáció

Alap URL: `http://your-domain.com/tiktok.php`

Minden kérés GET. A `token` paramétert tőlünk kapod.

A felhasználónév előtti `@` opcionális, kis- és nagybetű mindegy – `Streamer1`, `@streamer1` és `streamer1` mind ugyanaz.

---

## Státusz lekérdezése

```
?action=status&user=USERNAME
```

**Példa:**
```
/tiktok.php?action=status&user=streamer1
```

**Él:**
```json
{
    "live": true,
    "error": null
}
```

**Nem él:**
```json
{
    "live": false,
    "error": null
}
```

**TikTok nem elérhető (Python leállt vagy proxy hiba):**
```json
{
    "live": false,
    "error": "Timeout - TikTok API nem valaszol"
}
```

**Rate limit (15 kérés / 30 mp IP-nként):**
```json
{
    "live": false,
    "error": "Rate limit exceeded"
}
```

---

## Figyelőlista lekérdezése

```
?action=list_users&token=TOKEN
```

**Példa:**
```
/tiktok.php?action=list_users&token=your-token-here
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
        },
        "streamer2": {
            "live": false,
            "error": null,
            "updated_at": 1779124210,
            "updated_at_display": "20260518191150"
        }
    }
}
```

A `python.status` értéke `available` vagy `unavailable` – jelzi hogy a háttérben futó poller elérhető-e. `last_seen_seconds_ago` mutatja hány másodperce volt utoljára aktív.

---

## User hozzáadása a figyelőlistához

```
?action=add_user&user=USERNAME&token=TOKEN
```

**Példa:**
```
/tiktok.php?action=add_user&user=streamer1&token=your-token-here
```

**Válasz:**
```json
{
    "ok": true,
    "user": "streamer1"
}
```

Ha a user már szerepel a listán, szintén `ok: true` jön vissza, duplikátum nem keletkezik.

---

## User eltávolítása a figyelőlistáról

```
?action=remove_user&user=USERNAME&token=TOKEN
```

**Példa:**
```
/tiktok.php?action=remove_user&user=streamer1&token=your-token-here
```

**Válasz:**
```json
{
    "ok": true,
    "user": "streamer1"
}
```

---

## Hibák

| HTTP | Üzenet | Ok |
|---|---|---|
| 401 | `Unauthorized` | Hibás vagy hiányzó token |
| 400 | `Missing user parameter` | Nincs `user` paraméter megadva |
| 429 | `Rate limit exceeded` | Túl sok kérés egy IP-ről |