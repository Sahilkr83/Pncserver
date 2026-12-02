<dl class="space-y-3">
    @foreach ($application->form->fields as $field)
        @continue(! array_key_exists($field['id'], $application->answers))
        @php $answer = $application->answers[$field['id']]; @endphp
        <div>
            <dt class="font-medium">{{ $field['label'] }}</dt>
            <dd class="break-words whitespace-pre-wrap">{{ is_array($answer) ? implode(', ', $answer) : ($field['type'] === 'checkbox' && $answer !== null ? __($answer ? 'reseller.yes' : 'reseller.no') : ($answer ?? '—')) }}</dd>
        </div>
    @endforeach
</dl>
