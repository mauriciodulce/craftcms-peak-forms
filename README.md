<p align="center">
  <img src="https://raw.githubusercontent.com/mauriciodulce/craftcms-peak/main/public/visuals/statamic-peak-logo.svg" width="220" alt="Peak Logo" />
</p>

> 🚧 **Under construction.** This is an early draft of Peak Forms for Craft CMS 6, which is still in beta.

> **Credits.** Peak, its design, templates, content model and documentation are the work of [Rob de Kort](https://github.com/robdekort) and [Studio 1902](https://1902.studio). Peak Forms is not a port: it was written for Craft CMS, and its public form follows the behaviour of the form in Peak.

# Craft CMS Peak Forms

This is a plugin for [Peak for Craft CMS](https://github.com/mauriciodulce/craftcms-peak) that contains a form editor, forms that travel in your project config, encrypted submissions with permissions and an access log, an accessible public form with Cloudflare Turnstile, and email notifications.

[Read the docs](docs/README.md).

## How to Install

```bash
composer config repositories.craftcms-peak-forms vcs https://github.com/mauriciodulce/craftcms-peak-forms
composer require mauriciodulce/craftcms-peak-forms:dev-main
php artisan craft:plugin:install craftcms-peak-forms
```

You will have to manually add a `Form` field to your entry types and print it with `<x-craftcms-peak-forms::form :form="$entry->form" />`. To send the notifications, keep a queue worker running.

## Contributing
Contributions and discussions are always welcome, no matter how large or small.

Read more about [how you can contribute](https://peak.1902.studio/other/contributing.html) here.

## License
Peak for Craft CMS is licensed under the GNU General Public License v3.0. Please see [License File](LICENSE) for more information. Craft CMS itself is commercial software and has its own license.
