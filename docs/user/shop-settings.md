# Shop settings

> **Who is this for:** administrators of a site whose forms take payments.
> **What you will know:** how to enter your business details, tax status, tax rates and invoice numbers, what the
> setup check on a form's overview tells you, and who is told when something changes.

The shop settings say who sells: they appear on invoices and receipts and decide which VAT you charge. They apply to
every form and every webspace. Open them under *Yiggle Hive > Shop settings*. The menu item is there when
payments are switched on (`yiggle_hive.commerce.enabled`) and your role has the *Shop settings* permission
(`yiggle.hive.shop_settings`) in *Settings > User roles*: *View* to read them, *Edit* to change them. It is separate
from the *Payment* permission on purpose: someone who handles the payments of one form should not be able to change
the bank account on every invoice. The shop setup check on a form's overview also shows only with *View*.

The settings are one page with a list of its parts on the left; each part says how it stands, *Business details* is
marked *Needs attention* while a form paid online sends invoices and they still lack details, and a click jumps to a
part. Save with the bar at the bottom
of the page; *Undo changes* goes back to what was saved. With *View* only, the page reads and offers no button.

## Business details

| Setting | What to enter |
|---------|---------------|
| Company or organisation name, street and number, postal code, city | As they should appear on an invoice |
| Country | The country you sell from, anywhere in the world. Its tax rules apply to what you sell |
| State or province | Its code, for example `CA` for California or `ON` for Ontario. Only asked for a country whose taxes differ per state or province |
| Tax number | As it goes on your invoices. In the EU your VAT number with the country code, for example `NL123456789B01`, which must match the format of the chosen country; elsewhere your tax number as your tax office writes it. Only asked while you charge tax |
| Chamber of commerce number | Optional |
| Bank account (IBAN) | Checked for typing errors before it is saved; shown in groups of four |
| E-mail address for invoices | Shown on invoices, and where changes to the settings below are reported |
| Payment term in days | 0 to 365, 14 by default |
| Peppol ID for e-invoices | Only asked when you sell to businesses. Leave it empty: a Dutch seller is found by the chamber of commerce number, a Belgian seller by the enterprise number. Fill it in only if your accountant gave you another one, written as four digits, a colon and the number, for example `0106:12345678` |

The summary tells you how many details an invoice still lacks. A tax number only counts while you charge tax.

**Which tax rules apply.** A seller in an EU member state follows the EU VAT rules described below. A seller in any
other country charges their own rates: every customer pays the rate of your country for what they buy, wherever
they live, and you enter those rates yourself under *Tax rates*. Rules for selling across borders outside the EU,
such as US sales tax per state or GST in Australia, need an extension for that country.

## Tax

The switch **You charge tax** is on by default; turn it off when you use a small-business scheme (such as the
Dutch *kleineondernemersregeling*) or are an organisation outside VAT, such as many volunteer associations. Without
tax, tax disappears from the whole shop:

- a price is charged exactly as entered, and receipts, mails, the inbox and webhooks show no tax rows;
- price fields no longer ask for a tax rate or whether prices exclude tax, and the *Tax number*, *Region* and
  *Postal code* roles are no longer offered; a tax number field on a form is not checked and never stops a step;
- the invoice shows no tax column, only that no tax is charged.

What you set while charging tax is kept: turn the switch on again and every price field has its tax rate back.

Until the shop settings are saved for the first time, the bundle sells as a Dutch seller who charges VAT. The
questions below about the EU threshold, registrations outside the EU and checking VAT numbers only show for a seller
in an EU member state, once the country is saved.

### Tax rates

While you charge tax, the section lists the tax rates of your country: per rate type (*Standard rate*, *Reduced rate*
and *Second reduced rate*, each only once it has a rate) the rate in force, and under it any change still to come
(*Becomes 22% on 1 Jul 2027*). Official changes arrive with Yiggle Hive updates, so a change in the law usually applies
without you doing anything. *Set by you* marks a rate an administrator added.

Add a rate yourself to follow a change before an update, to correct a rate, or to use a rate type your business
charges that the list does not show, such as a second reduced rate. Choose **+ Add rate**, then the **Rate type**; the
rate in force for that type is filled in, or the field stays empty for a type without one. Type the rate (0 to 100%,
up to four decimals, for example `9`, `5.5` or `8.875`) and the first day it applies (today unless you change it), then choose
**Add rate**; **Cancel** closes the form. Your rate applies from that day; on a day where an official rate and yours start together, yours wins. A
rate type you add is offered on price fields from its start date. *Zero rate* needs no rate and is always offered.

A rate that is in force cannot be changed or removed, so what applied on any past day stays known; to correct it, add a
new rate from today. A rate of your own that has not started yet can be removed with **Remove**. Orders keep the VAT
they were calculated with, so no change of rate alters what a customer already paid. You stay responsible for the rates
you enter.

The rates follow the country as it is saved: after choosing another country, save the shop settings to see its rates.
The bundle ships the official rates of the EU member states, the United Kingdom, Norway and Switzerland; a seller in
another country starts with an empty list and adds a rate for every rate type their prices use. Until a rate type has
a rate, its prices carry no tax and the form's overview says so.

### Who buys and where

While you charge tax, the *Tax* section asks **Who buys?** (*Consumers only*, *Consumers and businesses* or *Businesses
only*) and **Where are your customers?** (*Only in my own country* or *Also abroad*). Every form follows these answers;
a form that sells to other customers says so under *Customers* on its *Payment* tab (see
[What is sold, who buys and where](payments.md#what-is-sold-who-buys-and-where)). Selling to businesses or abroad needs
a tax number or country field on the form; its overview says which one is missing.

### Selling across EU borders

Once you or a form sell abroad, the *Tax* section asks a seller in the EU: *Did you sell more than €10,000 in
products you send or digital services to consumers in other EU countries, this calendar year or last, or are you
registered for OSS?* Count without VAT and over all EU countries together; the threshold only applies when your
business is established in one EU country. Below it you charge your own VAT to every EU consumer; from the sale that
crosses it, or once registered for the One Stop Shop (which binds you for two years), a consumer in another EU country
pays the VAT of their own country. The bundle does not count your sales, which may also happen outside it. Online events
never use the threshold: a consumer abroad always pays their own country's VAT. Until you answer, you count as below the threshold, and the overview of
a form that sells products you send or something digital abroad reminds you. A change is listed on the *Activity* tab and reported to the invoice address.

### Selling something digital outside the EU

Once you or a form sell abroad, the *Tax* section also asks a seller in the EU *Countries outside the
EU where you are registered for VAT*: the United Kingdom, Norway or Switzerland. These countries tax digital services
to their consumers themselves: the United Kingdom from your first sale, Norway from NOK 50,000 a year, Switzerland from
CHF 100,000 a year of turnover worldwide. Choose a country only once you are registered there. A customer who gives
that country as their billing country then pays its VAT, for example "VAT 20% (United Kingdom)"; a business too, as the
bundle cannot check VAT numbers outside the EU. Leave it empty and customers there pay no VAT. Products you send and
online events are not taxed there by the bundle. A change is listed on the *Activity* tab and reported to the invoice
address.

### Checking against the official rates

With `commerce.tax_rate_check.enabled` on (see [Configuration](configuration.md)), the bundle compares your rates
every week with the official rates the European Commission publishes. A difference shows above the VAT rates as one
sentence, and on the overview of a form that charges VAT. Nothing changes until you act:

- **Standard rate differs.** "Standard rate in Belgium: officially 22% from 1 January 2028, you charge 21%." Choose
  **Add this rate** to add it from that date, as if you had typed it in.
- **Several standard rates.** The official data lists more than one rate for a day. Check which one applies and add it
  yourself.
- **Reduced rate not official.** The official data lists reduced rates per kind of product. When yours is none of
  them, the sentence names them; check which one fits what you sell and add it yourself.

The official data is not a legal reference and has contained mistakes, so check a difference against the law before
you change a rate. Rates of other member states are shown only once you charge consumers there their own VAT (the EU
threshold question). A week in which the Commission's service cannot be reached changes nothing; the *Processing*
dashboard shows it.

### Checking customers' VAT numbers

For a service, products you send or something digital, a business customer in another EU country who gives a valid VAT
number pays no VAT: the VAT is reverse-charged (see
[What is sold, who buys and where](payments.md#what-is-sold-who-buys-and-where)). A VAT number is always checked
for its format: it starts with the country code (Greece uses `EL`) and has the length and characters that country
issues. The register is only asked where the number can change the VAT, never for a ticket or products collected. A number in the wrong
format stops the step with "Enter a valid VAT number, starting with the country code".

Turn on **Check VAT numbers of business customers in the EU VAT register (VIES)** to also ask the European Commission's
register whether the number exists. It is off by default, and only offered while the shop or a form sells to businesses. With the check on:

- a number the register does not know stops the step, so the customer can correct it;
- a number the register confirms is reverse-charged;
- when the register cannot be reached (it is down, slow, or one visitor checked too many numbers), the order still goes
  through, but with the VAT of the customer's country. The submission shows **VAT number still to be checked**: check the
  number yourself and correct the invoice if it is valid.

Only the country code and the number are sent to the register; answers are kept for a day, so a customer who comes back
is not checked again. Each visitor can have 10 numbers checked per hour (`spam_protection.max_vat_checks`, see
[Configuration](configuration.md)).

## Invoices

Set how invoice numbers look: an optional **Text in front** (up to 12 letters, digits, `-`, `_`, `/` or `.`), whether
the number **starts with the year**, and the **number of digits** (3 to 8). The line below the fields shows your next
invoice number while you type, for example *Your next invoice: 2027-00001*.

## The setup check on a form's overview

The *Overview* tab of every form with prices shows, to whoever may see the shop settings, one sentence for each
of these, with a link to the part of the shop settings where you deal with it:

- business details an invoice still lacks, when the form is paid online and sends invoices;
- a rate you set that differs from the official rate in force, or that replaces an official change still to come;
- an official rate change that starts within 60 days. It needs nothing from you; it tells you prices change;
- a form that sells to businesses in other EU countries while VAT numbers are only checked for their format.

The last three only show while you charge VAT, and the rate sentences only for the rate types the form's prices
carry. A form paid in cash or by transfer without VAT on its prices, such as the sign-up of a volunteer organisation,
needs nothing from the shop settings and shows none of these.

## Who is told about a change

Every save that changes something is listed on the *Activity* tab of the shop settings, with who saved it and when.
The old and new value of each setting are kept with it.

Adding or removing a tax rate is listed there too, with the rate type, the rate and its start date.

When the **bank account**, the **tax number**, the **tax status**, the **VAT number check**, a **tax rate** or the
**e-mail address for invoices** changes, the e-mail address for invoices gets a short message naming what changed, without the new values. When that address itself
changes, both the old and the new address get the message. Before you save, a note beside the changed setting names
who will get it, or warns that nobody will while no address for invoices is filled in. If nobody in your organisation made the change, check the
shop settings and your user accounts straight away.

The mail goes out from the sender in `yiggle_hive.notifiers.email` (see [Configuration](configuration.md)).
