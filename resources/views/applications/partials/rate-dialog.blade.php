{{-- UC19 Give Feedback from History: opened by the Rate button (app.js). Without JavaScript, Rate opens the tracker. --}}
<dialog class="dialog" data-rate-dialog aria-labelledby="rate-title">
    <form method="POST" action="#" data-rate-form>
        @csrf
        <input type="hidden" name="return" value="history">
        <div class="dlg-body">
            <span class="dlg-icon dlg-icon-amber" aria-hidden="true"><x-icon name="star" /></span>
            <h2 class="dlg-title" id="rate-title" data-rate-title>Rate</h2>
            <p class="dlg-text">Rating is optional and cannot be changed later. Both reviews stay hidden until both parties have written one, or for {{ config('gigs.review_hidden_days') }} days.</p>
            @include('applications.partials.rate-input', ['idPrefix' => 'dialog-rating'])
            <div class="form-group dlg-field">
                <label for="dialog-review" class="form-label">Review <span class="form-hint">(optional)</span></label>
                <textarea id="dialog-review" name="review_text" rows="3" maxlength="1000" class="form-textarea"
                          placeholder="Describe your experience working with them."></textarea>
            </div>
        </div>
        <div class="dlg-actions">
            <button type="button" class="btn btn-outline" data-rate-cancel>Cancel</button>
            <button type="submit" class="btn btn-primary" data-rate-submit disabled>Submit feedback</button>
        </div>
    </form>
</dialog>
