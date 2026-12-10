@php
    use App\Support\Brand;
    $legalName = Brand::legal('legal_name');
    $legalDoc = Brand::legal('legal_document');
    $legalAddress = Brand::legal('legal_address');
    $legalEmail = Brand::legal('legal_email');
@endphp
<div class="legal-id">
    <strong>{{ Brand::name() }}</strong>
    @if ($legalName) <span>{{ $legalName }}</span> @endif
    @if ($legalDoc) <span>{{ strlen(preg_replace('/\D/', '', $legalDoc)) === 11 ? 'CPF' : 'CNPJ' }} {{ $legalDoc }}</span> @endif
    @if ($legalAddress) <span>{{ $legalAddress }}</span> @endif
    @if ($legalEmail) <span>Contato: <a href="mailto:{{ $legalEmail }}">{{ $legalEmail }}</a></span> @endif
</div>
