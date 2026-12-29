<?php

use const Dom\HTML_NO_DEFAULT_NS;

use CraftCms\Cms\Cache\CacheDependencyCollector;
use CraftCms\Cms\Cache\Events\CacheTagsInvalidated;
use CraftCms\Cms\Site\Sites;
use Dom\HTMLDocument;
use Dom\XPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form;

/** @return list<string> */
function repeatedIds(string $html): array
{
    preg_match_all('/ id="([^"]+)"/', preg_replace('#<template.*?</template>#s', '', $html), $ids);

    return array_values(array_diff_key($ids[1], array_unique($ids[1])));
}

it('prints nothing without a form', function (mixed $form) {
    expect(trim(html(['form' => $form])))->toBe('');
})->with([null, 'nonexistent']);

it('prints a form chosen by its handle, with the attributes of the site', function () {
    saveForm();

    expect(html(['form' => 'contact']))->toContain('class="peak-form mt-8"', '>Send</button>');
});

it('gives each copy of a form its own ids', function () {
    $form = saveForm();

    expect(repeatedIds(html(['form' => $form]).html(['form' => $form]).html(['form' => $form, 'id' => 'footer'])))->toBe([]);
});

it('keeps a form in a cached fragment whole, wherever the fragment was first printed', function () {
    saveForm();
    $fragment = "@craftCache(key: 'footer', global: true)<x-craftcms-peak-forms::form form=\"contact\" />@endCraftCache";
    $body = '<x-craftcms-peak-forms::form form="contact" />';

    Blade::render($body.$fragment);
    app()->forgetScopedInstances();
    expect(Blade::render($fragment))->toContain('js/peak-form.js', 'css/peak-form.css');

    app()->forgetScopedInstances();
    expect(repeatedIds(Blade::render($body.$fragment)))->toBe([]);
});

it('does not mix up a field called “summary” with the error summary', function () {
    $form = saveForm(['fields' => [NAME_UID => ['type' => 'text', 'handle' => 'summary', 'name' => 'Summary']], 'layout' => [[NAME_UID]]]);

    expect(repeatedIds(html(['form' => $form, 'fieldErrors' => ['summary' => 'Something is wrong'], 'message' => 'Please correct'])))->toBe([]);
});

it('sends the form to the folder of the site', function (string $page, string $script, ?string $baseUrl) {
    $form = saveForm();
    request()->server->set('SCRIPT_NAME', $script);
    $request = Request::create($page, server: ['SCRIPT_NAME' => $script, 'SCRIPT_FILENAME' => "/srv{$script}"]);
    app()->instance('request', $request);
    url()->setRequest($request);

    if ($baseUrl !== null) {
        app(Sites::class)->getCurrentSite()->setBaseUrl($baseUrl);
    }

    expect(html(['form' => $form]))->toContain('action="'.parse_url($page, PHP_URL_PATH).'peak-forms/'.FORM_UID.'"');
})->with([
    'root' => ['https://example.com/', '/index.php', null],
    'Craft in a folder' => ['https://example.com/shop/', '/shop/index.php', null],
    'site under a path' => ['https://example.com/es/', '/index.php', 'https://example.com/es/'],
]);

it('ties labels, instructions, errors and required state to every type of field', function () {
    $form = saveForm(everyType());
    $errors = array_fill_keys(array_column(everyType()['fields'], 'handle'), 'Something is wrong');
    $html = html(['form' => $form, 'fieldErrors' => $errors, 'message' => 'Please correct', 'id' => 'form-contact']);
    $page = new XPath(HTMLDocument::createFromString($html, LIBXML_NOERROR | HTML_NO_DEFAULT_NS));

    foreach (everyType()['fields'] as $field) {
        $id = "form-contact-{$field['handle']}";
        $label = $page->evaluate("string(//*[@data-peak-field='{$field['handle']}']//*[self::legend or self::label[@for='{$id}']][1])");
        $described = $page->evaluate("string(//*[@data-peak-field='{$field['handle']}']/descendant-or-self::*[@data-peak-described]/@aria-describedby)");

        expect($label)->toContain($field['name'])
            ->and(str_contains($label, '(required)'))->toBe($field['required'] ?? false)
            ->and($described)->toContain("{$id}-error")
            ->and($page->evaluate("count(//*[@id='{$id}-error'][.='Something is wrong'])"))->toBeGreaterThan(0.0)
            ->and($page->evaluate("count(//*[@data-peak-field='{$field['handle']}']/descendant-or-self::*[@aria-invalid='true'])"))->toBeGreaterThan(0.0)
            ->and($page->evaluate("count(//*[@data-peak-summary]//a[@href='#{$id}'])"))->toBe(1.0)
            ->and($page->evaluate("count(//*[self::input or self::select or self::textarea][@id='{$id}'])"))->toBe(1.0);
    }

    expect($page->evaluate("string(//*[@id='form-contact-textField']/@aria-describedby)"))->toStartWith('form-contact-textField-instructions ')
        ->and($page->evaluate("string(//*[@id='form-contact-textField']/@autocomplete)"))->toBe('name')
        ->and($page->evaluate("string(//*[@id='form-contact-emailField']/@autocomplete)"))->toBe('email')
        ->and($page->evaluate("string(//*[@id='form-contact-dateField']/@autocomplete)"))->toBe('bday');
});

it('never prints an element for an empty value', function () {
    $html = preg_replace('#<template.*?</template>#s', '', html(['form' => saveForm()]));

    expect($html)->toContainNone('data-peak-error', 'peak-form-instructions', 'aria-describedby', 'aria-invalid', 'value=""', 'data-peak-turnstile')
        ->and(preg_match('#<(p|ul|li|span|label|legend|div)[^>]*>\s*</\1>#', $html))->toBe(0);
});

/** The tags of a page that prints this form. */
function tagsOf(string|Form $form): array
{
    $collector = app(CacheDependencyCollector::class);
    $page = $collector->start();
    html(['form' => $form]);
    $collector->stop($page);

    return $page->getTags();
}

it('refreshes the cached pages that print a form when it changes', function (Closure $prepare, Closure $change) {
    $tags = tagsOf($prepare());

    Event::fake([CacheTagsInvalidated::class]);
    $change();

    Event::assertDispatched(fn (CacheTagsInvalidated $event): bool => array_intersect($event->tags, $tags) !== []);
})->with([
    'changed' => [fn () => saveForm(), fn () => saveForm(['button' => 'Send message'])],
    'deleted' => [fn () => saveForm(), fn () => app(Forms::class)->delete(app(Forms::class)->find(FORM_UID))],
    'was empty' => [fn () => saveForm(['fields' => [], 'layout' => []]), fn () => saveForm()],
    'was missing' => [fn () => 'contact', fn () => saveForm()],
]);
