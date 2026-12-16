<form method="post" class="d-inline" action="{{ route(auth()->user()->role.'.archive.batches.destroy', $batch) }}" data-confirm="Permanently delete this archived batch and all its requests, assessments, results, and related records from the database? This cannot be undone.">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete Batch</button>
</form>
