@foreach ($fields as $field)
    @continue(! $field['enabled'])
    @php
        $id = 'reseller-field-' . $field['id'];
        $binding = 'answers.' . $field['id'];
        $type = $field['type'];
        $preview = $preview ?? false;
        $control = 'form-input rounded-lg w-full border border-neutral bg-background px-3 py-2';
    @endphp
    @if ($type === 'section')
        <h3 class="text-xl font-semibold mt-4">{{ $field['label'] }}</h3>
    @elseif ($type === 'document')
        <div class="space-y-2">
            <label for="{{ $id }}" class="font-medium">{{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}</label>
            <input id="{{ $id }}" type="file" accept="image/jpeg,image/png,image/webp" disabled aria-describedby="{{ $id }}-help">
            <p id="{{ $id }}-help" class="text-sm">{{ __('reseller.queue.documents_unavailable') }}</p>
        </div>
    @elseif ($type === 'help')
        <p class="text-sm text-base/80">{{ $field['label'] }}</p>
    @else
        <div class="space-y-2">
            @if ($type === 'radio')
                <fieldset aria-describedby="{{ $id }}-help">
                    <legend class="font-medium">{{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}</legend>
                    @foreach ($field['options'] as $option)
                        <label class="flex items-center gap-2 mt-2">
                            <input type="radio" name="{{ $id }}" class="form-radio" value="{{ $option }}" @unless($preview) wire:model="{{ $binding }}" @endunless @if($field['required']) required @endif>
                            {{ $option }}
                        </label>
                    @endforeach
                </fieldset>
            @else
                <label for="{{ $id }}" class="font-medium">{{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}</label>
                @if ($type === 'textarea')
                    <textarea id="{{ $id }}" rows="4" class="{{ $control }}" placeholder="{{ $field['placeholder'] ?? '' }}" aria-describedby="{{ $id }}-help" maxlength="{{ $field['max_length'] ?? config('reseller.max_answer_length') }}" @unless($preview) wire:model="{{ $binding }}" @endunless @if($field['required']) required @endif></textarea>
                @elseif (in_array($type, ['select', 'multiple'], true))
                    <select id="{{ $id }}" class="{{ $control }}" aria-describedby="{{ $id }}-help" @unless($preview) wire:model="{{ $binding }}" @endunless @if($field['required']) required @endif @if($type === 'multiple') multiple @endif>
                        @if ($type === 'select') <option value="">{{ __('reseller.select') }}</option> @endif
                        @foreach ($field['options'] as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="{{ $id }}" type="{{ $type }}" class="{{ $type === 'checkbox' ? 'form-checkbox' : $control }}"
                        placeholder="{{ $field['placeholder'] ?? '' }}" aria-describedby="{{ $id }}-help"
                        @unless($preview) wire:model="{{ $binding }}" @endunless @if($field['required']) required @endif
                        @if($type === 'number') step="any" min="{{ $field['min_value'] ?? -1000000000 }}" max="{{ $field['max_value'] ?? 1000000000 }}" @endif
                        @if(in_array($type, \App\ResellerCore\FormSchema::LENGTH, true)) maxlength="{{ $field['max_length'] ?? config('reseller.max_answer_length') }}" @endif>
                @endif
            @endif
            <p id="{{ $id }}-help" class="text-sm text-base/80">{{ $field['help'] ?? '' }}</p>
            @error($binding) <p role="alert" class="text-sm text-red-500">{{ $message }}</p> @enderror
            @if ($type === 'multiple')
                @foreach ($errors->get($binding . '.*') as $messages)
                    @foreach ($messages as $error)
                        <p role="alert" class="text-sm text-red-500">{{ $error }}</p>
                    @endforeach
                @endforeach
            @endif
        </div>
    @endif
@endforeach
