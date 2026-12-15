@php
    $archivedEvaluation = $appointment->is_archived || $appointment->archived_at;
@endphp
@if(($appointment->status === 'Under review' && !$archivedEvaluation) || $archivedEvaluation)
    @php
        $isPersonality = $appointment->isPersonality();
        $includeInterpretation = old('include_interpretation', filled($appointment->interpretationText()));
        $includeRemarks = old('include_remarks', filled($appointment->remarks));
    @endphp
    <section class="col-12 no-print" aria-label="Counselor evaluation">
        <hr>
        <h3 class="h5 text-warning"><i class="bi bi-clipboard2-check me-2"></i>{{ $archivedEvaluation ? 'Edit Archived Evaluation' : 'Counselor Evaluation' }}</h3>
        <p class="text-muted small">{{ $isPersonality ? "Review the student's results above and edit the remarks." : "Review the student's results above, optionally edit the interpretation, remarks, and recommendation." }}</p>
        <form method="post"
              data-evaluation-form
              action="{{ route(auth()->user()->role.'.guidance-appointments.evaluate', $appointment) }}"
              @if($evaluationInModal ?? false) data-review-evaluate @endif>
            @csrf
            @if($errors->any())
                <div class="alert alert-danger" role="alert"><ul class="mb-0">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul></div>
            @endif
            @if($appointment->test_category === 'psychological')
            <div class="mb-3">
                <div class="form-check mb-2">
                    <input type="hidden" name="include_interpretation" value="0">
                    <input class="form-check-input" type="checkbox" name="include_interpretation" value="1"
                           id="include-interpretation-{{ $appointment->getKey() }}" data-include-interpretation
                           aria-controls="interpretation-entry-{{ $appointment->getKey() }}" @checked($includeInterpretation)>
                    <label class="form-check-label fw-bold" for="include-interpretation-{{ $appointment->getKey() }}">
                        Include III. Interpretation in report (optional)
                    </label>
                </div>
                <div id="interpretation-entry-{{ $appointment->getKey() }}" data-interpretation-entry @if(!$includeInterpretation) hidden @endif>
                    <label class="form-label" for="eval-interpretation-{{ $appointment->getKey() }}">III. Interpretation</label>
                    <div class="small mb-2 d-grid gap-2" aria-label="Interpretation suggestions">
                        @foreach($appointment->interpretationOptions() as $option)
                            @if(str_starts_with($option, 'PHQ-9 guidance: '))
                                @php($phq9Guidance = substr($option, strlen('PHQ-9 guidance: ')))
                                <div>
                                    <p class="mb-1 fw-semibold">PHQ-9</p>
                                    @foreach(preg_split('/(?<=[.!?])\s+/', $phq9Guidance) as $guidanceLine)
                                        <p class="mb-1">{{ $guidanceLine }}</p>
                                    @endforeach
                                </div>
                            @else
                                <p class="mb-0">{{ $option }}</p>
                            @endif
                        @endforeach
                    </div>
                    <textarea class="form-control @error('interpretation') is-invalid @enderror" id="eval-interpretation-{{ $appointment->getKey() }}" name="interpretation" rows="4" maxlength="5000" data-psychological-interpretation placeholder="Paste or enter the interpretation here">{{ old('interpretation', $appointment->interpretationText() ?? '') }}</textarea>
                    @error('interpretation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            @endif
            <div class="mb-3">
                <label class="form-label fw-bold" for="eval-administered-by-{{ $appointment->getKey() }}">Administered By</label>
                <select class="form-select @error('administered_by') is-invalid @enderror" id="eval-administered-by-{{ $appointment->getKey() }}" name="administered_by" data-administered-by>
                    <option value="">Select who administered the test</option>
                    @foreach(\App\Models\GuidanceAppointment::ADMINISTERED_BY_OPTIONS as $key => $option)
                        <option value="{{ $key }}" @selected(old('administered_by', $appointment->administered_by) === $key)>{{ $option }}</option>
                    @endforeach
                </select>
                @error('administered_by')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @if($appointment->test_category === 'psychological')
            <div class="mb-2 form-check">
                <input type="hidden" name="include_remarks" value="0">
                <input class="form-check-input" type="checkbox" name="include_remarks" value="1"
                       id="include-remarks-{{ $appointment->getKey() }}" data-include-remarks
                       aria-controls="remarks-entry-{{ $appointment->getKey() }}" @checked($includeRemarks)>
                <label class="form-check-label fw-bold" for="include-remarks-{{ $appointment->getKey() }}">
                    Include remarks in report (optional)
                </label>
            </div>
            @endif
            <div class="mb-3" id="remarks-entry-{{ $appointment->getKey() }}" data-remarks-entry @if($appointment->test_category === 'psychological' && !$includeRemarks) hidden @endif>
                <label class="form-label fw-bold" for="eval-remarks-{{ $appointment->getKey() }}">
                    <span data-remarks-number data-with-interpretation="IV." data-without-interpretation="III.">{{ $appointment->test_category === 'psychological' && $includeInterpretation ? 'IV.' : 'III.' }}</span> Remarks <span class="text-muted fw-normal">(Counselor notes)</span>
                </label>
                <textarea class="form-control" id="eval-remarks-{{ $appointment->getKey() }}" name="remarks" rows="4" maxlength="5000"
                          placeholder="Enter your clinical remarks here…">{{ old('remarks', filled($appointment->remarks) ? $appointment->remarks : $appointment->defaultEvaluationRemarks()) }}</textarea>
            </div>
            @unless($isPersonality)
            <div class="mb-3">
                <label class="form-label fw-bold"><span data-recommendation-number data-with-interpretation="V." data-without-interpretation="IV.">{{ $appointment->test_category === 'psychological' && $includeInterpretation ? ($includeRemarks ? 'V.' : 'IV.') : ($appointment->test_category === 'psychological' && !$includeRemarks ? 'III.' : 'IV.') }}</span> Recommendation</label>
                @if($appointment->test_category === 'psychological')
                    @foreach(\App\Services\PsychologicalReportService::RECOMMENDATIONS as $option)
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="recommendations"
                                   id="rec-{{ $appointment->getKey() }}-{{ $loop->index }}"
                                   value="{{ $option }}"
                                   @checked(old('recommendations', $appointment->recommendations) === $option)>
                            <label class="form-check-label" for="rec-{{ $appointment->getKey() }}-{{ $loop->index }}">{{ $option }}</label>
                        </div>
                    @endforeach
                @else
                    @foreach(['Highly Interested / Strong Affinity', 'Moderately Interested', 'Mildly Interested', 'For Career Counseling'] as $option)
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="recommendations"
                                   id="rec-{{ $appointment->getKey() }}-{{ $loop->index }}"
                                   value="{{ $option }}"
                                   @checked(old('recommendations', $appointment->recommendations) === $option)>
                            <label class="form-check-label" for="rec-{{ $appointment->getKey() }}-{{ $loop->index }}">{{ $option }}</label>
                        </div>
                    @endforeach
                @endif
            </div>
            @endunless
            <div class="border rounded p-3 mb-3 bg-light">
                <h4 class="h6">Evaluation checklist</h4>
                <ul class="small mb-3" aria-live="polite">
                    <li data-evaluation-check="administeredBy">Administered by: select a designate.</li>
                    @if($appointment->test_category === 'psychological')<li data-evaluation-check="interpretation">Interpretation: optional, not included.</li>@endif
                    <li data-evaluation-check="remarks">Remarks: optional, not included.</li>
                    @unless($isPersonality)<li data-evaluation-check="recommendation">Recommendation: select a disposition.</li>@endunless
                    <li data-evaluation-check="confirmation">Review confirmation: pending.</li>
                </ul>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="review_confirmed" value="1" id="review-confirmed-{{ $appointment->getKey() }}"
                           @checked(old('review_confirmed', $appointment->evaluationIsComplete()))>
                    <label class="form-check-label" for="review-confirmed-{{ $appointment->getKey() }}">{{ $isPersonality ? 'I reviewed the assessment results and remarks, including any default text.' : 'I reviewed the assessment results, optional interpretation and remarks, and recommendation, including any default text.' }}</label>
                </div>
                <p class="small text-muted mt-2 mb-0">You can save a draft without confirmation. Complete this checklist before archiving or marking a batch assessment as reviewed.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" name="action" value="save" class="btn btn-outline-primary" formnovalidate>
                    <i class="bi bi-floppy me-1"></i>{{ $isPersonality ? 'Save Remarks' : 'Save Remarks and Recommendation' }}
                </button>
                @if(!$archivedEvaluation && !$appointment->batch_id)
                <button type="submit" name="action" value="complete_and_archive" class="btn btn-success">
                    <i class="bi bi-archive me-1"></i>Save &amp; Move to Archive
                </button>
                @endif
            </div>
        </form>
    </section>
    @endif

