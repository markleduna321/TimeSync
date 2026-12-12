# TimeSync Documentation

| Document | Audience | Contents |
|---|---|---|
| [project-overview.md](./project-overview.md) | Everyone | What TimeSync does, tech stack, architecture, roles, modules, pages, conventions |
| [setup.md](./setup.md) | Developers / DevOps | Requirements, install, `.env`, database, running, production build, tests & QA scripts |
| [api-timelogs.md](./api-timelogs.md) | Integrators / developers | Full time-log API: employee web endpoints and external desktop/biometric endpoints |
| [api-external.md](./api-external.md) | Integrators | External API: token issuance, employee/schedule sync, time-log push, sync workflow |
| [api-tracker.md](./api-tracker.md) | Integrators | AsuraTrack desktop app API: self-scoped tokens, bootstrap, punches, activity, idle logs, R2 screenshots |
| [biometric-integration.md](./biometric-integration.md) | Integrators | Step-by-step guide for connecting biometric terminals via a bridge app |
| [`../TIMESYNC_USER_GUIDE.txt`](../TIMESYNC_USER_GUIDE.txt) | Admins, managers, employees | End-user guide for daily use |
| [`../dev-logs/`](../dev-logs/) | Developers | Per-feature development history |

## Quick links

- **Push biometric punches:** `POST /api/external/time-logs/punch` · [docs](./api-timelogs.md#b2-punch-event-endpoints-recommended-for-biometric-devices)
- **Get a device token:** `POST /api/external/auth/token` · [docs](./api-external.md#authentication)
- **Sync employees:** `GET /api/external/users` · [docs](./api-external.md#users)
