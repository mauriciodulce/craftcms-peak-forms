<div class="peak-form-summary" role="group" aria-labelledby="{{ $id }}-error-summary" tabindex="-1" autofocus data-peak-summary>
    <p id="{{ $id }}-error-summary" data-peak-message>{{ $message }}</p>
    @if ($fieldErrors)
        <ul data-peak-errors>
            @foreach ($fieldErrors as $handle => $error)
                <li data-peak-error-for="{{ $handle }}"><a href="#{{ $id }}-{{ $handle }}">{{ $error }}</a></li>
            @endforeach
        </ul>
    @endif
</div>
