{{-- Maanden waarin een kanaal loopt. Niets aangevinkt = het hele jaar. --}}
<details class="months-pick">
  <summary>{{ $label }}</summary>
  <div class="months-grid">
    @foreach (\App\Models\Plan::MONTHS as $i => $mn)
    <label><input type="checkbox" name="{{ $name ?? 'active_months' }}[]" @isset($form) form="{{ $form }}" @endisset value="{{ $i + 1 }}" @checked(in_array($i + 1, $selected, true))> {{ $mn }}</label>
    @endforeach
  </div>
  <p class="hint" style="margin:6px 0 0">Niets aangevinkt is het hele jaar. Het budget wordt over de aangevinkte maanden verdeeld volgens het seizoen. Klik daarna op {{ isset($form) ? 'Alles bewaren' : 'Toevoegen' }}.</p>
</details>
