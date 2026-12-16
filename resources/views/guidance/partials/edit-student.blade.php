<details class="my-2"><summary class="btn btn-sm btn-outline-primary">Edit student</summary>
    <form method="post" action="{{ route(auth()->user()->role.'.guidance-appointments.student.update', $appointment) }}" class="border rounded p-2 mt-2">
        @csrf @method('PATCH')
        <label class="form-label">Student ID <input class="form-control form-control-sm" name="student_id_number" value="{{ $appointment->student_id_number }}"></label>
        <label class="form-label">First name <input class="form-control form-control-sm" name="first_name" value="{{ $appointment->applicant?->first_name }}" required></label>
        <label class="form-label">Middle name <input class="form-control form-control-sm" name="middle_name" value="{{ $appointment->applicant?->middle_name }}"></label>
        <label class="form-label">Last name <input class="form-control form-control-sm" name="last_name" value="{{ $appointment->applicant?->last_name }}" required></label>
        <label class="form-label">Section <input class="form-control form-control-sm" name="origin_section" value="{{ $appointment->origin_section }}"></label>
        <button class="btn btn-sm btn-primary">Save</button>
    </form>
</details>
