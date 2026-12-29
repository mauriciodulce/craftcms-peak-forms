# Peak Forms Documentation

How forms, submissions and notifications work. To install the plugin, read the [README](../README.md).

After an update, run `php artisan craft:up`. Composer publishes the scripts and styles by itself; if you edit them, run `php artisan craft:setup:publish`.

## Where Everything Lives

| | YAML | Database |
| --- | --- | --- |
| Name, fields, layout, texts and Turnstile of a form | Yes | Yes, written from the YAML |
| Plugin settings | Yes | |
| Submissions and the access log | Never | Only here |
| Notifications, their recipients and the log of sent emails | Never | Only here |

Each form has its own file in `config/craft/project/peakForms`. `layout` is a list of rows, and each row is a list of up to four fields:

```yaml
fields:
  22222222-2222-4222-8222-222222222222: # Full name
    autocomplete: name
    handle: fullName
    name: 'Full name'
    required: true
    type: text
  33333333-3333-4333-8333-333333333333: # Email
    handle: email
    name: Email
    required: true
    type: email
  44444444-4444-4444-8444-444444444444: # Best time to call
    handle: bestTime
    instructions: 'We call from Monday to Friday'
    name: 'Best time to call'
    options:
      - Morning
      - Afternoon
    required: false
    type: radio
button: Send
handle: contact
layout:
  -
    - 22222222-2222-4222-8222-222222222222 # Full name
    - 33333333-3333-4333-8333-333333333333 # Email
  -
    - 44444444-4444-4444-8444-444444444444 # Best time to call
name: Contact
successMessage: 'Thank you. We have received your message.'
turnstile: false
```

| Key of a field | |
| --- | --- |
| `type` | `text`, `email`, `tel`, `textarea`, `date`, `select`, `radio`, `checkboxes` or `checkbox` |
| `name` | The label. Craft copies it as a comment beside each UID |
| `handle` | Starts with a letter; letters, numbers and underscores. Unique in the form |
| `required` | `true` or `false` |
| `instructions` | Optional. Shown under the label |
| `options` | Only for `select`, `radio` and `checkboxes` |
| `autocomplete` | Optional. What the browser can fill in: `name`, `given-name`, `family-name`, `email`, `tel`, `bday`, `street-address`, `address-level2`, `address-level1`, `postal-code`, `organization` or `off` |

`button`, `successMessage` and `turnstile` can be left out.

You can edit the file by hand. `php artisan craft:up` applies it, here and on any other server. If a row names a field that does not exist, repeats one or has more than four, `craft:up` stops, says which row is wrong and keeps the saved form.

Keep the UID of a field when you change its label or handle. Craft identifies the field by it.

When `allowAdminChanges` is off, the editor is read-only.

## Printing a Form

Add a **Form** field to any entry type, let the author choose the form, and print it:

```blade
<x-craftcms-peak-forms::form :form="$block->contactForm" />
```

It prints nothing when there is no form. You can also name one: `<x-craftcms-peak-forms::form form="contact" />`.

Several forms fit in one page, because each one gets a random `id`. Pass your own to link to a form or to test it: `<x-craftcms-peak-forms::form :form="$block->contactForm" id="contact" />` can be reached at `#contact`.

If a form is missing for a while, for example before a deploy brings its file, the field keeps the choice. Its value is then a form with only its `uid`, so check `$block->contactForm?->exists` before you print a heading for it.

The form checks each answer when the visitor leaves the field, and everything again when it is sent. It works without JavaScript, except with Turnstile. A visitor can send 10 forms a minute (with IPv6, each /64 network counts as one visitor). Behind a proxy or load balancer, set your trusted proxies in Laravel, or every visitor will share that limit and the same IP address.

### Styling

The plugin only brings a neutral layout: it takes the font and colours of the page. To use your own classes, publish the views and edit the ones you need. Delete the others, so they keep receiving updates:

```bash
php artisan vendor:publish --tag=craftcms-peak-forms-views
```

There is one view per type of field in `resources/views/vendor/craftcms-peak-forms/form/fields`. Remove the `<link>` in `assets.blade.php` if you do not want the layout either. The script finds its way by the `data-peak-*` attributes, so keep them.

### Turnstile

Set the keys in `.env` and turn Turnstile on in each form. Without keys, those forms cannot be sent.

```dotenv
TURNSTILE_SITE_KEY=
TURNSTILE_SECRET_KEY=
```

Cloudflare's script loads when the visitor starts filling the form in, not before. The plugin does not send answers or the visitor's IP address to Cloudflare, but the visitor's browser connects to it directly.

## Notifications

In **Forms → Notifications** you choose who gets an email when somebody sends a form. A form can have several. They are content of each site, so they can be edited in every environment, also when `allowAdminChanges` is off. They have their own permission, **Manage notifications**, and nobody but administrators has it at first.

The email says that there is a new submission, names the form and the date, and links to the submission. It never includes the answers. The one exception is **Replies go to**: if you choose the answer of an email field, the visitor's address travels in the `Reply-To` header. It is off by default, and only people who can see the submissions of that form can choose it. While a notification sends that address, nobody else can change its recipients or turn it on.

A form that is deleted keeps its notifications. They work again if the form comes back with the same UID.

### They Need a Queue

The emails go out through Laravel's queue, with the mailer and the sender of Craft's email settings, so a mail server that is down never affects the visitor. Keep a worker running in production:

```bash
php artisan queue:work
```

Without a worker, Craft runs the queue from the browser of the next person who opens a page or the control panel. That can take hours in a quiet site, and never happens on pages that come from a cache such as a CDN. With `QUEUE_CONNECTION=sync` each email is sent once, right after the visitor gets the answer, and is not tried again.

The links in the emails use `APP_URL`, or Craft's `baseCpUrl` if there is one. Set it to the real address of the site. The dates use the time zone of Craft's general settings.

### What Happened With Each Email

Below the notifications there is a log of every email, without its text or its recipients. Its statuses are:

| | |
| --- | --- |
| Waiting | In the queue, for its first try or for the next one |
| Accepted by the mail server | It left the site. That does not mean that it arrived |
| Not sent | It surely did not go out. A person can retry it from Craft's queue manager |
| May have arrived | Nobody knows. It is never sent again, not even with “Retry all” |
| Not needed | The notification or the submission was gone before it went out |

An email that surely did not go out is tried again after 1 minute, 5 minutes, 30 minutes and 2 hours. If a worker dies before it starts with an email, that email is “Not sent” and waits for a person. The submission is always in the control panel, whatever happens with its emails.

### Repeated Emails

The plugin sends an email again only when something proves that it was not taken:

- **SMTP and sendmail:** the connection failed before the end of the email, or the server refused it.
- **Mailers with an API, such as Amazon SES:** the provider answered with an error (but not 502 or 504, which come from a machine in between), or the connection never opened.

Anything else is “May have arrived”. What the plugin cannot control is a mailer that repeats requests by itself. The AWS SDK does: when it loses an answer it asks up to three times, so the same email can go out three times, and an earlier lost answer can hide behind a later error. Turn that off in `config/services.php` and leave the new tries to the plugin:

```php
'ses' => [
    // key, secret and region
    'retries' => 0,
    'http' => ['connect_timeout' => 5, 'timeout' => 20],
],
```

The same happens with Laravel's `failover` and `roundrobin` mailers: if the first server takes the email and loses the answer, they give it to the next one.

### Delivery Status

The table `peakforms_deliveries` has `messageId`, `providerStatus` and `providerStatusDate` for a connector that hears from your mail provider.

### Changing the Emails

```bash
php artisan vendor:publish --tag=craftcms-peak-forms-mail
```

There is an HTML version and a plain text one, and both get `$text`, `$formName`, `$date`, `$submissionId` (`null` in a test) and `$url`.

## Submissions

```php
app(RecordSubmission::class)($form, ['fullName' => 'Jane Example'], $request->ip());
```

Each submission keeps the questions as they were when it was sent, so changing or deleting a form does not change or delete old submissions. Deleted submissions go to Craft's trash, where they can be restored until Craft empties it (30 days by default).

The plugin cannot be uninstalled while it has submissions. Export what you need and delete them permanently first.

### Who Can See Them

To view, export and delete submissions and to see the access log are separate permissions. Each person also needs the forms they may see, or every form. The submissions of a deleted form are only for people with every form.

### Access Log

The plugin writes down who viewed, exported, deleted or restored each submission, and when. It never writes down what the submission says. Deletions by Craft itself appear as “Automatic”.

### Retention

In the plugin settings you can choose how many days to keep submissions. It is off by default. Older submissions are deleted permanently, without going through the trash, when Craft collects garbage. Schedule `php artisan craft:gc` if you need it to happen on time.

## Privacy

- Answers and IP addresses are encrypted in the database with your `APP_KEY`. Without that key they cannot be read again. If you change it, keep the old one in `APP_PREVIOUS_KEYS`.
- They are kept out of the search index, the activity log, the serialized element, the session and the URLs. The plugin also stops Craft from writing them in the application log when a form is sent.
- The IP address can be saved in full (default) or anonymized, in the plugin settings. Anonymizing removes the last number of an IPv4 address and keeps the first 48 bits of an IPv6 address.
- The CSV export is a readable copy of the answers, without the IP address. Look after the file.
- Database backups have the encrypted answers. Keep them apart from the `APP_KEY`. They also have the recipients of the notifications, which are not encrypted.
- The queue only gets the number of each email. Errors of the mail server are saved without addresses or passwords.
- Laravel's `log` mailer writes whole emails, with their recipients, in the application log. Do not use it in production.
- These are technical safeguards. Whether your site meets a law such as HIPAA or GDPR also depends on your hosting, your contracts and how you work.

## Tests

The tests need PostgreSQL and an empty database called `peak_forms_test`, which they wipe.

```bash
composer test          # Pint, Larastan and Pest
npm run lint           # ESLint
npm run format:check   # Prettier
npm run test:js        # Tests of the scripts
```

`composer lint` and `npm run format` fix the style.
