<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakForms\Http\Requests\SubmitFormRequest;
use MauricioDulce\PeakForms\Models\Submission;

const PROBE = 'Zzyzx Placeholder';
const PROBE_IP = '198.51.100.77';

beforeEach(function () {
    $this->log = storage_path('logs/peak-forms-test.log');
    File::delete($this->log);
    config([
        'app.debug' => true,
        'logging.default' => 'traces',
        'logging.channels.traces' => ['driver' => 'single', 'path' => $this->log, 'level' => 'debug'],
    ]);
    saveForm();
});

afterEach(fn () => File::delete($this->log));

function traces(): string
{
    return implode("\n", [
        File::exists(test()->log) ? File::get(test()->log) : '',
        serialize(session()->all()),
        serialize(Cache::getStore()),
    ]);
}

it('leaves no answer and no address in the log, the session or the cache', function (array $body, array $headers, int $status) {
    $this->withServerVariables(['REMOTE_ADDR' => PROBE_IP])
        ->post('/peak-forms/'.FORM_UID, $body, $headers)
        ->assertStatus($status);

    expect(traces())->toContainNone(PROBE, 'zzyzx@', PROBE_IP);
})->with([
    'stored' => [['answers' => ['fullName' => PROBE, 'email' => 'zzyzx@example.com']], ['Accept' => 'application/json'], 201],
    'stored without JavaScript' => [['answers' => ['fullName' => PROBE]], [], 201],
    'refused' => [['answers' => ['fullName' => PROBE, 'email' => 'zzyzx@']], [], 422],
    'one field' => [['answers' => ['email' => 'zzyzx@']], ['Accept' => 'application/json', 'Precognition' => 'true'], 422],
    'spam' => [['answers' => ['fullName' => PROBE], SubmitFormRequest::HONEYPOT => 'x'], [], 422],
]);

it('leaves no answer in the log when it cannot be stored', function () {
    Schema::drop(Submission::TABLE);

    $response = $this->withServerVariables(['REMOTE_ADDR' => PROBE_IP])
        ->postJson('/peak-forms/'.FORM_UID, ['answers' => ['fullName' => PROBE, 'email' => 'zzyzx@example.com']])
        ->assertServerError();

    expect(File::get($this->log))->toContain(Submission::TABLE)
        ->and(traces())->toContainNone(PROBE, 'zzyzx@', PROBE_IP)
        ->and($response->getContent())->toContainNone(PROBE, 'zzyzx@', PROBE_IP);
});
