@foreach($projects as $project)
    @php($optionValue = ($projectOptionValue ?? 'name') === 'id' ? $project->id : $project->name)
    <option value="{{ $optionValue }}" @selected((string)($selectedProject ?? '') === (string)$optionValue)>{{ $project->name }}</option>
@endforeach
