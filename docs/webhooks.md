# Outgoing webhooks

Editors add webhooks to a form under **Details → Webhooks**: an `https` address, when it is called
and a secret that is generated on save. The developer of the receiving system needs all three.

## Events

| Event | When |
|-------|------|
| `submission.created` | A submission was stored, before any payment. |
| `submission.completed` | The payment succeeded, or the form was completed without payment. |

## Request

`POST` with `Content-Type: application/json` and these headers:

| Header | Content |
|--------|---------|
| `X-Form-Wizard-Event` | The event, e.g. `submission.completed`. |
| `X-Form-Wizard-Delivery` | Stable id of this delivery; the same on every retry. Use it to ignore duplicates. |
| `X-Form-Wizard-Signature` | `t=<unix time>,v1=<signature>` (see below). |

Answer with any `2xx` status within 10 seconds. Redirects are not followed.

## Payload (version 1)

```json
{
  "version": 1,
  "id": "4f1c…",
  "event": "submission.completed",
  "occurredAt": "2026-11-23T20:15:00+01:00",
  "form": { "id": "0193…", "title": "Avondvierdaagse 2027" },
  "submission": {
    "reference": "0193…",
    "createdAt": "2026-11-23T20:14:31+01:00",
    "status": "completed",
    "currency": "EUR",
    "totalCents": 1500
  },
  "answers": [
    { "step": "0193…", "name": "first_name", "label": "First name", "type": "text", "value": "Jan", "display": "Jan" },
    { "step": "0193…", "name": "distance", "label": "Distance", "type": "choice_with_price", "value": "10", "display": "10 km" }
  ],
  "receipt": {
    "currency": "EUR",
    "lines": [ { "label": "Distance", "description": "10 km", "group": null, "item": null, "amountCents": 1500 } ],
    "subtotalCents": 1376,
    "vat": [ { "rate": "9", "netCents": 1376, "vatCents": 124 } ],
    "totalCents": 1500
  }
}
```

- `answers` lists every input field in form order, also when it was left empty (`null`). Fields hidden
  by a rule are `null`. `value` is the stored value (option values, `true`/`false`, `Y-m-d` dates, lists
  for repeatable groups); `display` is the readable value as shown in mails.
- `submission.status` is one of `open`, `pending`, `completed`, `cancelled`, `failed`, `expired`, `refunded`.
- Amounts are integer cents. `vat` is empty when no VAT rates are configured.
- New keys may be added within version 1; existing keys keep their meaning.

## Verifying the signature

The signature is the hex HMAC-SHA256 of `<t>.<raw request body>` with the webhook secret. Compare it in
constant time and reject requests whose `t` is more than five minutes old:

```php
[$t, $v1] = sscanf($request->headers->get('X-Form-Wizard-Signature'), 't=%d,v1=%s');
$expected = hash_hmac('sha256', $t . '.' . $request->getContent(), $secret);

if (! hash_equals($expected, (string) $v1) || abs(time() - $t) > 300) {
    throw new AccessDeniedHttpException();
}
```

## Delivery and retries

Deliveries are Messenger messages (`Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook`). Route them to an
asynchronous transport; a failed delivery (network error, timeout, non-2xx answer) throws, so the
transport's retry strategy retries it with its backoff:

```yaml
framework:
    messenger:
        routing:
            'Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook': async
```

Only public `https` addresses are accepted, both when saving and when sending: the HTTP client refuses
private, loopback and reserved IP addresses after DNS resolution. The **Webhook log** tab on a form
shows the last 20 attempts per webhook with their result.
