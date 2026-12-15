(() => {
    function update(form) {
        const remarks = form.querySelector('[name="remarks"]');
        const interpretation = form.querySelector('[name="interpretation"]');
        const includeInterpretation = form.querySelector('[name="include_interpretation"][type="checkbox"]');
        const includeRemarks = form.querySelector('[name="include_remarks"][type="checkbox"]');
        const interpretationEntry = form.querySelector('[data-interpretation-entry]');
        const remarksEntry = form.querySelector('[data-remarks-entry]');
        const administeredBy = form.querySelector('[name="administered_by"]');
        const recommendation = form.querySelector('[name="recommendations"]:checked');
        const confirmation = form.querySelector('[name="review_confirmed"]');
        const hasInterpretation = !!includeInterpretation?.checked;
        const hasRemarks = includeRemarks ? includeRemarks.checked : true;
        if (interpretationEntry) interpretationEntry.hidden = !hasInterpretation;
        if (interpretation) interpretation.disabled = !hasInterpretation;
        if (remarksEntry) remarksEntry.hidden = !hasRemarks;
        if (remarks) remarks.disabled = !hasRemarks;
        form.querySelectorAll('[data-remarks-number]').forEach(label => {
            label.textContent = hasInterpretation ? label.dataset.withInterpretation : label.dataset.withoutInterpretation;
        });
        const recommendationNumber = ['III.', 'IV.', 'V.'][Number(hasInterpretation) + Number(hasRemarks)];
        form.querySelectorAll('[data-recommendation-number]').forEach(label => { label.textContent = recommendationNumber; });
        const checks = {
            interpretation: `Interpretation: ${hasInterpretation ? (interpretation?.value.trim() ? 'included' : 'enter a result or uncheck the option') : 'optional, not included'}.`,
            administeredBy: `Administered by: ${administeredBy?.value ? 'selected' : 'required before finalizing'}.`,
            remarks: `Remarks: ${hasRemarks ? (remarks?.value.trim() ? 'included' : 'enter notes or uncheck the option') : 'optional, not included'}.`,
            recommendation: `Recommendation: ${recommendation ? 'selected' : 'required before finalizing'}.`,
            confirmation: `Review confirmation: ${confirmation?.checked ? 'confirmed' : 'pending'}.`,
        };
        form.querySelectorAll('[data-evaluation-check]').forEach(item => { item.textContent = checks[item.dataset.evaluationCheck]; });
    }
    function initialize(root) {
        if (root.matches?.('[data-evaluation-form]')) update(root);
        root.querySelectorAll?.('[data-evaluation-form]').forEach(update);
    }
    initialize(document);
    new MutationObserver(changes => changes.forEach(change => change.addedNodes.forEach(initialize)))
        .observe(document.body, {childList: true, subtree: true});
    ['input', 'change'].forEach(type => document.addEventListener(type, event => {
        const form = event.target.closest('[data-evaluation-form]');
        if (!form) return;
        form.querySelectorAll('input, textarea, select').forEach(input => input.setCustomValidity(''));
        update(form);
    }));
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.matches('[data-evaluation-form]')) return;
        const confirmation = form.querySelector('[name="review_confirmed"]');
        const finalizing = ['archive', 'complete_and_archive'].includes(event.submitter?.value);
        if (!finalizing && !confirmation?.checked) return;
        const remarks = form.querySelector('[name="remarks"]');
        const interpretation = form.querySelector('[name="interpretation"]');
        const administeredBy = form.querySelector('[name="administered_by"]');
        const recommendationInputs = form.querySelectorAll('[name="recommendations"]');
        const recommendation = form.querySelector('[name="recommendations"]:checked');
        let invalid;
        const includeInterpretation = form.querySelector('[name="include_interpretation"][type="checkbox"]');
        const includeRemarks = form.querySelector('[name="include_remarks"][type="checkbox"]');
        if (includeInterpretation?.checked && interpretation && !interpretation.value.trim()) invalid = interpretation;
        else if (administeredBy && !administeredBy.value) invalid = administeredBy;
        else if ((!includeRemarks || includeRemarks.checked) && !remarks?.value.trim()) invalid = remarks;
        else if (recommendationInputs.length > 0 && !recommendation) invalid = recommendationInputs[0];
        else if (!confirmation?.checked) invalid = confirmation;
        if (invalid) {
            event.preventDefault();
            event.stopImmediatePropagation();
            invalid.setCustomValidity('Complete the evaluation checklist before finalizing.');
            invalid.reportValidity();
        }
    }, true);
})();
