<div id="peak-form-errors" class="error-summary" tabindex="-1" role="group" aria-labelledby="peak-form-errors-title">
    <h2 id="peak-form-errors-title">{{ trans_choice('{1} The form was not saved: :count error|[2,*] The form was not saved: :count errors', $errors->count()) }}</h2>
    <ul class="errors">
        @foreach ($errors->getMessages() as $key => $messages)
            @php([$group, $field, $attribute] = [...explode('.', $key), null, null])

            @foreach ($messages as $message)
                <li>
                    @if ($group === 'fields')
                        <a href="#peak-form-editor" data-peak-field="{{ $field }}" data-peak-attribute="{{ $attribute }}">{{ $message }}</a>
                    @elseif ($group === 'form')
                        {{ $message }}
                    @else
                        <a href="#{{ $group }}">{{ $message }}</a>
                    @endif
                </li>
            @endforeach
        @endforeach
    </ul>
</div>
