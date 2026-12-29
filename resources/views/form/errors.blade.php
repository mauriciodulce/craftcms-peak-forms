@includeWhen($field->error, 'craftcms-peak-forms::form.error', ['message' => $field->error])
<template data-peak-error-template>
    @include('craftcms-peak-forms::form.error', ['message' => ''])
</template>
