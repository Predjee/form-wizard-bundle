# Permissions per form

> **Who is this for:** administrators who set up user roles for several teams working with forms.
> **What you will know:** how to limit a form, and everything that belongs to it, to the roles of one team.

By default the *Form Wizard* permissions in *Settings > User roles* apply to every form (see
[Operating](operating.md#before-you-go-live)). When several teams share one site, you can limit a single form to the
roles that work with it.

## Limit a form to some roles

1. Open the form and go to the *Permissions* tab. You only see this tab with the *Security* permission on
   `yiggle.hive.forms` (tick it in *Settings > User roles*).
2. Add the roles that may work with this form and tick what each may do: view, add, edit, delete.
3. Save.

A role that is not in the list, or has *View* unticked, no longer sees the form. A form without any roles on its
*Permissions* tab works as before: the role permissions decide.

## What a form's permissions cover

The permissions of a form apply to everything that belongs to it, on top of the role permissions:

| Part of the form | Needs on the form | And the role permission |
|------------------|-------------------|-------------------------|
| The form in the forms list, its tabs and the form picker on pages | View | `yiggle.hive.forms` |
| Changing, deleting, test mails | Edit, delete, add | `yiggle.hive.forms` |
| Its submissions, file downloads, resent confirmations | View, edit, delete | `yiggle.hive.submissions` |
| Exporting its submissions | View | `yiggle.hive.submissions_export` |
| Its webhooks, deliveries, test messages and secrets | View, edit | `yiggle.hive.integrations` |
| Discount codes and code series limited to it, the series download | View, edit | `yiggle.hive.payment` |

A form's permissions can only take away what a role may do, never add to it. A role with view on submissions but
no access to form A sees the submissions of every other form, but not those of form A, also not by opening a link to
them.

## Good to know

- **Search shows the title.** Sulu's admin search does not know about permissions per form, so a restricted form's
  title can show up in the search results. Opening it is refused.
- **The processing dashboard is not limited per form.** It is meant for technical roles and shows submissions waiting
  for a confirmation across all forms. Only give `yiggle.hive.processing` to roles that may see that.
- **Discount codes valid for every form** stay visible to every role with the *Payment* permission. A code or series
  limited to several forms needs access to every one of them, both to see it and to change it, and an editor can only
  limit a code to forms they may edit.
- **Shop settings are not per form.** They apply to every form, so `yiggle.hive.shop_settings` is a role permission
  only. Give it to the roles that may change the bank account and VAT details.
