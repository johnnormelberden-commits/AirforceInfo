function doPost(event) {
  try {
    const expectedKey = String(PropertiesService
      .getScriptProperties()
      .getProperty('GMAIL_RELAY_KEY') || '').trim();

    const request = JSON.parse(event.postData.contents || '{}');
    const providedKey = String(request.key || '').trim();
    if (!expectedKey) {
      return jsonResponse({ ok: false, error: 'key_not_configured' });
    }
    if (!providedKey || providedKey !== expectedKey) {
      return jsonResponse({ ok: false, error: 'unauthorized' });
    }

    const recipient = String(request.to || '').trim();
    const subject = String(request.subject || '').trim();
    const htmlBody = String(request.html || '');
    const plainBody = String(request.text || '');
    const senderName = String(request.senderName || 'CMO Information System').slice(0, 100);

    if (
      !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(recipient) ||
      recipient.length > 254 ||
      !subject || subject.length > 200 ||
      (!htmlBody && !plainBody) ||
      htmlBody.length > 30000 ||
      plainBody.length > 30000
    ) {
      return jsonResponse({ ok: false, error: 'invalid_request' });
    }

    if (MailApp.getRemainingDailyQuota() < 1) {
      return jsonResponse({ ok: false, error: 'daily_quota_exceeded' });
    }

    MailApp.sendEmail({
      to: recipient,
      subject: subject,
      body: plainBody || 'Please view this message in an HTML-compatible email client.',
      htmlBody: htmlBody || undefined,
      name: senderName
    });

    return jsonResponse({ ok: true });
  } catch (error) {
    console.error('Mail relay send failed: ' + String(error));
    return jsonResponse({ ok: false, error: 'send_failed' });
  }
}

function jsonResponse(value) {
  return ContentService
    .createTextOutput(JSON.stringify(value))
    .setMimeType(ContentService.MimeType.JSON);
}

function authorizeMailRelay() {
  return MailApp.getRemainingDailyQuota();
}
