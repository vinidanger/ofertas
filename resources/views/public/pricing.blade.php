@extends('layouts.public')
@section('title', 'Planos')

@section('content')
<section class="py-5">
    <div class="container">
        <h1 class="text-center fw-bold mb-2">Escolha seu plano</h1>
        <p class="text-center text-muted mb-5">Todos começam com teste grátis. Cancele quando quiser. Pagamento por cartão (recorrente) ou Pix.</p>
        @include('public._plans')
    </div>
</section>
@endsection
