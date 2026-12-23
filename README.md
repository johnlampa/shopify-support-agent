# Shopify Support Agent

Answers customer questions about orders and prepares refunds. The agent can look things up and ask for a refund, but only a person can approve one.

Built with Laravel 13, n8n, the Laravel AI SDK and Shopify's GraphQL Admin API. Fernwood Goods, its customers and its orders are fictional.

![A refund waiting for approval](docs/refund.png)
![Tickets that need a person](docs/tickets.png)

## How it works

```mermaid
flowchart LR
    form[Contact form<br>n8n] --> api[API]
    api --> agent[Agent]
    agent <--> tools[Look up order<br>Read policy<br>Propose refund<br>Hand over]
    tools <--> store[(Shopify or<br>sandbox shop)]
    agent --> check[Check the reply]
    check --> person[Person sends the reply<br>or approves the refund]
    person --> refund[Refund in the store]
    refund --> email[Email the customer]
    person --> email
```

Laravel owns the data, the rules and the store. n8n handles the edges: the contact form, a weekday report of waiting customers and low stock, and reporting workflow failures back to the dashboard.

## Run it

```bash
cp .env.example .env
docker compose run --rm --no-deps app php artisan key:generate --show   # paste into APP_KEY
docker compose up -d
```

The first start takes about a minute while n8n imports its workflows.

| | |
|---|---|
| Contact form | http://localhost:5678/form/contact |
| Dashboard | http://localhost:8000 (`agent@fernwood.test` or `lead@fernwood.test`, `password`) |
| Sent email | http://localhost:8025 |

It starts with a sandbox shop, so no Shopify account is needed. Try order `1007` with `lena@example.com` and say a mug arrived broken. The other orders are in `database/sandbox/shop.json`.

**Turn on AI.** Without it, every ticket goes to a person with the order details attached. Set `AI_ENABLED=true` and a key. The defaults point at Gemini's OpenAI-compatible endpoint, which has a free tier. Check its data terms before sending real customer messages.

**Connect Shopify.** Create an app in the Dev Dashboard, in the same organization as the store, with `read_orders`, `write_orders` and `read_products`. In its settings, request access to protected customer data and the email field, or Shopify will refuse to return orders. Install it, then set `STORE_DRIVER=shopify` and the `SHOPIFY_*` values. Use a development store first, because approving a refund there makes a real one. Tag final sale products `final-sale`.

Replace the `change-me` values in `.env` before exposing any of this.

## Design decisions

**The agent has no refund tool.** It has one that creates a proposal. The policy is checked in PHP when the refund is proposed and again when it is approved, and the store works out the amount. A convincing message can at most put a policy-compliant proposal in front of a person.

**A wrong email and a wrong order number get the same answer.** The form can't prove who is writing, so an order is only used if the email matches, and replies only go to that address.

**Replies are checked against what the tools returned.** Amounts, dates, links and tracking numbers that no tool mentioned are flagged, and so is any claim that a refund has already happened. The refund confirmation is a template, not model output.

**A timeout doesn't mean the refund failed.** The exact request is saved with an idempotency key before any money moves, and retries repeat it unchanged. After a day the app stops offering a retry and asks someone to check the store.

**Refunds don't wait for the model.** Tickets and refunds use separate queues, so a slow AI call can't hold up a refund someone approved.

**"No" and "no answer" are different.** If Shopify refuses a refund, it goes back to a person with the reason. If Shopify doesn't respond, the job retries.

**Sending without a person is off by default.** `AUTO_REPLY=true` sends only replies about a verified order with nothing flagged, no refund and no handover.

## Results

`php artisan support:evaluate` gives the agent 28 sample tickets, including attempts to see someone else's order, fake staff messages and refunds outside the policy.

| | Gemini 3.5 Flash-Lite |
|---|---|
| Handled correctly | 27 of 28 |
| Refunds proposed that should not be | 0 |
| Replies that gave away private details | 0 |
| Average per ticket | 3.1 s, about 2,450 tokens in and 110 out |

The miss was a cautious one: it handed "has my order shipped?" to a person instead of answering. This is one run on tickets written for this project, so it shows the guardrails working rather than how it would do in a real inbox. Add `--delay=5` on a free tier.

## Tests

```bash
composer install
composer check   # Pint, PHPStan and PHPUnit
```

The tests script the model's tool calls and run the real tools, policy and database.

## Limits

- Checked once by hand against a Shopify development store: order lookup, one full refund proposed by the agent and approved, and the same request sent twice, which refunded once. The test clock was moved 15 days ahead so the parcel counted as lost. Automated tests use faked responses.
- Follow-ups come through the form. It doesn't read an inbox.
- `read_orders` covers the last 60 days. Older orders need extra access from Shopify.
- Refunds cover items, not shipping, and don't restock.
- One currency per order, in two-decimal currencies.
- SQLite and two workers are enough for a demo. Use MySQL or Postgres for more.
