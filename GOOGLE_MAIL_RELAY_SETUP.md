# Free Render email relay setup

Render's Free web service blocks outbound SMTP. This Apps Script web app sends the login and password-reset emails from your Gmail account over HTTPS instead.

## Create the relay

1. Open [Google Apps Script](https://script.google.com/) while signed into the Gmail account that should send the emails, then create a new project.
2. Replace the editor contents with [`google-mail-relay.gs`](google-mail-relay.gs) and save.
3. In **Project Settings**, add a Script Property named `GMAIL_RELAY_KEY`. Generate a long random value in PowerShell with:

   ```powershell
   [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
   ```

5. Click **Deploy > New deployment**, choose **Web app**, set **Execute as** to yourself, and set access to **Anyone** so Render can call it. Deploy and copy the web app URL ending in `/exec`.

4. Select `authorizeMailRelay` in the function list, click **Run**, and approve the mail permission for your account.
5. Click **Deploy → New deployment**, choose **Web app**, set **Execute as** to yourself, and set access to **Anyone** so Render can call it. Deploy and copy the web app URL ending in `/exec`.

## Configure Render

In the Render service's **Environment** settings, add:

- `GMAIL_RELAY_URL` — the Apps Script web app URL ending in `/exec`
- `GMAIL_RELAY_KEY` — the same random value stored in Script Properties

Save and redeploy the service. The sender will be the Gmail account that owns/deploys the Apps Script. You can remove the old `SMTP_USERNAME`, `SMTP_PASSWORD`, and other SMTP variables from Render and revoke the old Gmail App Password.

Consumer Google accounts have an Apps Script limit of 100 email recipients per day; quotas can change. See [Google Apps Script quotas](https://developers.google.com/apps-script/guides/services/quotas).
