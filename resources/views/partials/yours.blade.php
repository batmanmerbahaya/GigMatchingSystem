{{--
    The top of Find Jobs and My Postings: the green stub with Coming up beside it. With nothing coming up, the
    stub takes the full width.
--}}
<div @class(['yours', 'has-coming' => $comingUp->isNotEmpty()])>
    @include('partials.stub')
    @includeWhen($comingUp->isNotEmpty(), 'partials.coming-up')
</div>
