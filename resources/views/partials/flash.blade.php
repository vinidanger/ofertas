@if (session('success'))
    <div class="alert alert-success d-flex gap-2 align-items-start"><i class="bi bi-check-circle-fill"></i><div class="text-break">{{ session('success') }}</div></div>
@endif
@if (session('error'))
    <div class="alert alert-danger d-flex gap-2 align-items-start"><i class="bi bi-exclamation-triangle-fill"></i><div class="text-break">{{ session('error') }}</div></div>
@endif
@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
