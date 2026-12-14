@if (session('status') || $errors->any())
<div class="toasts" role="status" aria-live="polite">
  @if (session('status'))<div class="flash toast" data-autohide>{{ session('status') }}<button type="button" class="toast-x" aria-label="Sluiten" onclick="this.parentNode.remove()">×</button></div>@endif
  @if ($errors->any())<div class="errors toast"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul><button type="button" class="toast-x" aria-label="Sluiten" onclick="this.parentNode.remove()">×</button></div>@endif
</div>
<script>setTimeout(function () { document.querySelectorAll('[data-autohide]').forEach(function (t) { t.classList.add('out'); setTimeout(function () { t.remove(); }, 400); }); }, 6000);</script>
@endif
