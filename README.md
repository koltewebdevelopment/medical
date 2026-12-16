# Medical Store

Legacy PHP application for medical-store inventory, sales, and reporting.

## Render deployment

Create a Render Web Service from this repository and select the **Docker** runtime. Leave the root directory as `.` and let Render use the repository's `Dockerfile`; no custom build or start command is needed. The container listens on Render's `PORT` (default `10000`).

## Environment variables

Copy `.env.example` to `.env` for local configuration, or add the values in the Render service's Environment settings:

- `CLOUDFLARE_ACCOUNT_ID`
- `CLOUDFLARE_API_TOKEN`
- `D1_DATABASE_ID`
- `BASE_URL` (optional)
- `D1_API_URL` and `D1_API_SECRET` (optional, when using a D1 Worker proxy)

Keep `.env` and all real credentials out of GitHub. Rotate any token that has been shared publicly.

## Cloudflare D1

The schema and idempotent seed statements are in `database/d1_schema.sql`. Apply them to the intended existing D1 database before testing the app. Database access uses Cloudflare's server-side D1 API; the API token must only be configured as a secret environment variable.

The legacy login handler still contains a local MySQL connection, so D1-backed login has not yet been verified. Do not treat the app as production-ready until login and the main CRUD flows have been tested against D1.