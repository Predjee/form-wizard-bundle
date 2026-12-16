# Tax

> **Who is this for:** site builders who sell through forms and need to know which tax each customer pays.
> **What you will know:** which tax rules apply to your shop, what each set of rules charges, and where you set it up.

## Your country picks the rules

The country in the [Shop settings](shop-settings.md#business-details) decides which tax rules apply to every sale. Yiggle
Hive ships two sets of rules; a developer can add rules for other countries (see
[Writing a tax regime](../developer/extending/tax-regime.md)).

| You sell from | Rules | Tax is called |
|---------------|-------|---------------|
| A member state of the EU | EU VAT | *VAT* (*btw* in Dutch) |
| Any other country | Your own rates | *Tax* |

Receipts, mails, invoices and the admin use that name: *VAT 21%* and *Subtotal excl. VAT*, or *Tax 8.875%* and
*Subtotal excl. tax*.

## EU VAT

What you sell, who buys and where they are decide the VAT, as
[Payments](payments.md#what-is-sold-who-buys-and-where) explains: your VAT at home, the customer's VAT once you are above the EU threshold, a reverse charge
for businesses with a valid VAT number. Outside the EU, products you send are an export at 0%; something digital and an
online event carry your VAT unless you are registered in the customer's country.

Set up in the *Tax* section of the shop settings:

1. Keep **You charge tax** on, unless you use a small-business scheme or are an exempt organisation.
2. Check the VAT rates of your country. The official rates of every member state ship with Yiggle Hive.
3. Answer **Who buys?** and **Where are your customers?**; a form can differ on its *Payment* tab.
4. Once you or a form sell abroad, answer the EU threshold question, and choose the countries outside the EU where you
   are registered for VAT if you sell something digital there.
5. Turn on the check of VAT numbers in the EU VAT register when you sell to businesses in other EU countries.

## Your own rates

Every customer pays the rate of your country for the rate type of the price, wherever they live. There are no rules
for selling across borders: when a customer's country taxes the sale too, that is yours to handle.

Set up in the *Tax* section of the shop settings:

1. Keep **You charge tax** on, unless you charge none.
2. Add a rate for every rate type your prices use: *Standard rate*, *Reduced rate*, *Second reduced rate*, with up to
   four decimals (`8.875`). Until a rate type has a rate, its prices carry no tax and the form's *Overview* says so.
3. Fill in your state or province only where your taxes differ per state; invoices then name it.

A tax number a business customer gives goes on the invoice as written; it never changes the tax.

## What stays yours to do

Yiggle Hive charges what the rules say and keeps every decision on the order, but it does not file returns, register
you anywhere or keep proof of export. The rules follow the law as the maintainers read it; no tax adviser reviewed them.
Ask your accountant when in doubt.
