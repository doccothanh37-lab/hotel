# Provider integration notes

## MoMo

The application uses MoMo's `captureWallet` create flow (`POST /v2/gateway/api/create`) and server-to-server IPN. The IPN is validated with HMAC-SHA256 and checked against local `partnerCode`, `orderId`, and exact VND amount. A redirect query string is informational only and cannot settle an order.

- Sandbox: `https://test-payment.momo.vn`
- Production: `https://payment.momo.vn`
- IPN endpoint: `/webhook-momo.php`

Use credentials supplied by MoMo for the correct environment. Do not share credentials in support chats or commit them to source control.

## Bank transfer callback adapter

There is no single universal direct-bank API. The included endpoint is a narrow adapter contract for a bank connector or an approved bank integration service. Adapt authentication, signature, transaction fields and duplicate-event behavior to the selected bank's published merchant API documentation.

## Zalo OA

The OA must authorize the application. The application needs a current access token and the recipient's OA-scoped UID. The OA platform limits which message category can be sent and when; proactive transactional messages should use an approved ZBS template where applicable. The current sample sends OA consultation text and is not a substitute for template approval or OAuth token rotation.
