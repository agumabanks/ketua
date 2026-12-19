<section class="aw-panel p-3 mb-3">
    <h2 class="h5">Payment providers</h2>
    <p>New top-ups <strong>{{ ['pesapal'=>'Pesapal','obpay'=>'ObPay','paused'=>'Paused'][$routing->provider] }}</strong>
        · Revision {{ $routing->version }}</p>
    <p>ObPay uses direct phone approval on compatible apps. Earlier app versions use Pesapal when available.
        Pausing blocks new top-ups on every version. Existing payments stay with their original provider.</p>
    @foreach($pending as $group)
        <div>{{ $group->payment_provider ?? 'Unassigned' }} · {{ $group->total }} pending · oldest {{ $group->oldest }} UTC</div>
    @endforeach
    @if($canRoute)
        <hr>
        <h3 class="h6">ObPay readiness</h3>
        <ul>
        @foreach($checks as $label=>$ready)
            <li>{{ $label }} — {{ $ready ? 'Ready' : 'Needs attention' }}</li>
        @endforeach
        </ul>
        <form method="post" action="{{ route('payments.providers.check') }}">@csrf
            <button type="submit" class="btn btn-light">Check ObPay merchant without charging</button>
        </form>
        <form method="post" action="{{ route('payments.providers.update') }}" class="mt-3">@csrf
            <input type="hidden" name="version" value="{{ $routing->version }}">
            <fieldset>
                <legend class="h6">Choose a new route</legend>
                @foreach(['pesapal'=>'Pesapal','obpay'=>'ObPay','paused'=>'Pause new top-ups'] as $value=>$name)
                    <label class="me-3"><input type="radio" name="provider" required value="{{ $value }}"
                        @disabled($value === $routing->provider || ($value==='obpay' && in_array(false, $checks, true)))> {{ $name }}</label>
                @endforeach
            </fieldset>
            <label for="provider-reason" class="mt-2">Reason for this change</label>
            <input id="provider-reason" name="reason" class="form-control" required minlength="5" maxlength="255">
            <label class="d-block mt-2"><input type="checkbox" name="confirmed" value="1" required> I confirm this change for new top-ups.</label>
            <button type="submit" class="btn btn-primary mt-2">Change provider</button>
        </form>
    @endif
</section>
