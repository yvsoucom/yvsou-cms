SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin REST health contract

Every independently deployed plugin exposes:

`GET /api/v1/health`

Core sends `X-Plugin-Instance-ID` and `X-Plugin-Instance-Secret`. The plugin
must authenticate both values against its own configured instance identity and
return a JSON response:

```json
{
  "status": "ok",
  "plugin": "eduplugin",
  "instance_id": "immutable-instance-id",
  "version": "1.2.3"
}
```

Core verifies HTTP success, JSON content, status, plugin slug, and exact
instance ID. Redirects are disabled. Remote endpoints require HTTPS with
normal certificate and hostname verification. Plain HTTP is permitted only
for loopback addresses on the same host.

Core records health state, last check time, last healthy time, latency, and a
sanitized failure reason. A failed or stale check prevents routing. Health
checks never start, stop, restart, or otherwise manage the plugin process.

A new instance is disabled by default. Registration, credential delivery,
health success, and explicit administrative enablement are separate steps.
