<details class="d-inline-block"><summary class="btn btn-sm btn-outline-primary">Edit</summary>
<form method="post" action="{{ route(auth()->user()->role.'.archive.testing.update', $entry) }}" class="border rounded p-2 mt-2">@csrf @method('PATCH')
    <label>First name <input class="form-control form-control-sm" name="first_name" value="{{ $entry->first_name }}" required></label>
    <label>Middle name <input class="form-control form-control-sm" name="middle_name" value="{{ $entry->middle_name }}"></label>
    <label>Last name <input class="form-control form-control-sm" name="last_name" value="{{ $entry->last_name }}" required></label>
    <label>Student ID <input class="form-control form-control-sm" name="student_number" value="{{ $entry->student_number }}"></label>
    <button class="btn btn-sm btn-primary">Save</button>
</form></details>
@unless($entry->batch_id)
<form method="post" class="d-inline" action="{{ route(auth()->user()->role.'.archive.testing.restore', $entry) }}" data-confirm="Restore this request to the testing queue?">@csrf<button class="btn btn-sm btn-outline-success">Unarchive</button></form>
@endunless
<form method="post" class="d-inline" action="{{ route(auth()->user()->role.'.archive.requests.destroy', $entry) }}" data-confirm="Permanently delete this testing request and its related assessments and results?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
