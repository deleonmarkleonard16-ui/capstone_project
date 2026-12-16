<details class="d-inline-block"><summary class="btn btn-sm btn-outline-primary">Edit batch name</summary>
    <form method="post" action="{{ route(auth()->user()->role.'.guidance-batches.archive.update', $batch) }}" class="p-2">@csrf @method('PATCH')
        <label>Batch name <input name="batch_name" value="{{ $batch->batch_name }}" required maxlength="255"></label>
        <button class="btn btn-sm btn-primary">Save</button>
    </form>
</details>
<form method="post" class="d-inline" action="{{ route(auth()->user()->role.'.guidance-batches.archive.restore', $batch) }}" data-confirm="Restore this batch to the testing queue?">@csrf<button class="btn btn-sm btn-outline-success">Unarchive</button></form>
@include('admin.partials.archive-delete-batch')
