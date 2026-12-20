@extends('catering.layout')

@php($isKitchen = $account->can('viewKitchenRecap', \App\Models\CateringOrder::class))
@php($isCourier = $deliveries !== null)
@section('title', 'Panel '.$staffRole)
@section('main-class', $isCourier || $isKitchen || $account->can('viewOversight', \App\Models\CateringOrder::class) ? 'wide' : '')

@section('content')
    @if ($isKitchen)
        @include('catering.kitchen-panel')
    @elseif ($isCourier)
        @include('catering.courier-panel')
    @else
        <div class="panel-header admin-overview">
            <div>
                <p class="admin-kicker">PANEL {{ strtoupper($staffRole) }}</p>
                <h1>Panel {{ $staffRole }}</h1>
                <p>Masuk sebagai <strong>{{ $account->name }}</strong>.</p>
            </div>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="secondary" type="submit">Keluar</button>
            </form>
        </div>

        @can('viewOversight', \App\Models\CateringOrder::class)
            <div class="kitchen-entry">
                <div>
                    <h2>Pantau operasional harian</h2>
                    <p>Lihat ringkasan progres pesanan, keberangkatan, susulan, dan penutupan sisa secara real-time (read-only).</p>
                </div>
                <a class="kitchen-button" href="{{ route('catering.panel.oversight') }}">Pantau operasional <span aria-hidden="true">→</span></a>
            </div>
        @else
            <p class="panel-block">Akunmu sudah aktif. Fitur operasional untuk peran ini belum tersedia.</p>
        @endcan
    @endif
@endsection
