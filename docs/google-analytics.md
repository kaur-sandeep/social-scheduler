# Google Analytics 4 integration setup

The admin integration uses Google OAuth authorization code flow and the read-only `analytics.readonly` scope. OpenID, email, and profile scopes identify the connected account. Tokens are encrypted with Laravel's `APP_KEY`.

## Google Cloud setup

1. Create or select a project in Google Cloud Console.
2. Enable **Google Analytics Admin API** and **Google Analytics Data API**.
3. Configure the OAuth consent screen and add the administrators who will connect accounts as test users if the app remains in testing mode.
4. Create an OAuth client ID of type **Web application**. Add the deployed URL plus `/admin/integrations/google-analytics/callback` as an authorized redirect URI.
5. Set these values in `.env` (use the same redirect URI in Google Cloud):

   ```dotenv
   GOOGLE_ANALYTICS_CLIENT_ID=...
   GOOGLE_ANALYTICS_CLIENT_SECRET=...
   GOOGLE_ANALYTICS_REDIRECT_URI=https://your-host/admin/integrations/google-analytics/callback
   ```

   `APP_KEY` must be set and backed up because Laravel uses it to encrypt stored tokens. Do not commit `.env` or OAuth credentials.
6. Each connected Google user must have at least Viewer access to the GA4 properties that should appear.
7. Run `php artisan migrate` and `php artisan config:clear`. Then open `/admin/integrations/google-analytics` as an administrator.

The admin property list assigns each GA4 property to an existing project. The application does not currently store website URLs on project records; URLs are shown when Google returns one for a property. Assignments are unique per project.

No daily email or scheduler is created by this integration. `App\Services\GoogleAnalyticsService::report()` returns sessions, default channel group, and source/medium data over a requested date range (for example, `yesterday`, `7daysAgo`, or `30daysAgo`).

The Analytics Overview page and daily email show **Daily Traffic Progress** for Belize On Top, Wheels Belize, and Tourist Point. They sum GA4 sessions for yesterday, the last 7 completed days, and the current month through yesterday, with a channel breakdown for each matched property. The dashboard uses an explicit project assignment when available and otherwise matches the connected property's name.

## Deployment troubleshooting

Laravel must be able to write generated package manifests and runtime files. Ensure `bootstrap/cache` and `storage` exist and are writable by the PHP/web-server user. On Linux, replace `www-data` below with the actual PHP-FPM or web-server account:

```sh
mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data bootstrap/cache storage
chmod -R ug+rwX bootstrap/cache storage
```

If property discovery fails, check the latest `storage/logs/laravel.log` entry. The GA4 integration logs Google's HTTP status and error message without logging OAuth tokens. Confirm both Analytics APIs are enabled and the connected account has access to a GA4 property.

If the error says `Google Analytics Admin API has not been used ... or it is disabled`, enable **Google Analytics Admin API** (`analyticsadmin.googleapis.com`) in the Google Cloud project named in that error. Also enable **Google Analytics Data API** (`analyticsdata.googleapis.com`) in the same OAuth client project. Select the project in the Cloud Console before enabling the APIs; Google documents this in its [API enablement guide](https://docs.cloud.google.com/service-usage/docs/enable-disable). Wait a few minutes for the change to propagate, then use **Refresh properties** on the connected account. The account authorization has already completed, so reconnecting is generally unnecessary.
