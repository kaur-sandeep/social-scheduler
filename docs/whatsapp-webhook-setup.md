# WhatsApp Cloud API delivery status setup

The callback URL is `https://YOUR_HOST/webhooks/whatsapp`. It supports Meta's GET verification challenge and signed POST notifications. Configure these server environment values, then clear Laravel's config cache:

```env
WHATSAPP_WEBHOOK_VERIFY_TOKEN=use-a-long-random-value
META_APP_SECRET=the-meta-app-secret
```

In Meta for Developers, open the WhatsApp Business Account webhook configuration, set the callback URL and the same verify token, verify the callback, and subscribe the `messages` field. Meta sends the signature used by this application when posting status updates; the app secret is required to validate it.

Set `WHATSAPP_TEST_TEMPLATE_NAME` and `WHATSAPP_TEST_TEMPLATE_LANGUAGE` to an approved template with one body text placeholder (`{{1}}`). The template test button sends a sample value for that placeholder.

## Daily report to the manager

The daily report uses the same WhatsApp settings and manager number as the template test. Set these server environment values:

```env
WHATSAPP_ENABLED=true
WHATSAPP_TEST_RECIPIENT=international_number_with_country_code
WHATSAPP_TEST_TEMPLATE_NAME=approved_report_template
WHATSAPP_TEST_TEMPLATE_LANGUAGE=en_US
```

`WHATSAPP_TEST_RECIPIENT` is the manager's number in international format, digits only. The approved template must contain exactly one body text placeholder, `{{1}}`, for the generated report summary. Suggested body: `Daily business report: {{1}}. Please review the figures above.` The generated summary includes Tourist Point and Wheels Belize sales, Tourist Point website and campaign traffic, and Android/iOS app download fields. App download values show as unavailable until a data source supplies them. Create and approve the template in WhatsApp Manager before enabling delivery.

The scheduled report is sent by the same `report:send-daily-social-summary` command as the existing email, at the same scheduled time (currently 23:55 in `MANAGER_REPORT_TIMEZONE`). Email sending remains unchanged. The Analytics Overview page shows **Send WhatsApp Report Test** when the shared WhatsApp settings are configured. That button generates a current report and sends it only to `WHATSAPP_TEST_RECIPIENT`; it does not send the email.

Delivery status updates are asynchronous. The Analytics Overview page polls the stored record for up to 30 seconds and shows the last status received. If Meta accepted the send but no webhook arrives, it reports that delivery is still unconfirmed. Check webhook delivery in Meta's app dashboard and the Laravel log; sending again is a separate manual action.
