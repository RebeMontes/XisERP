<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden de servicio {{ $order->order_number }}</title>
    <style>
        @page {
            size: letter portrait;
            margin: 28px;
        }

        body {
            color: #202a35;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9px;
            line-height: 1.4;
        }

        h1 {
            color: #17365d;
            font-size: 20px;
            margin: 0 0 4px;
        }

        h2 {
            background: #eaf0f6;
            border-bottom: 1px solid #b8c7d8;
            color: #17365d;
            font-size: 11px;
            margin: 12px 0 6px;
            padding: 5px;
        }

        h3 {
            color: #17365d;
            font-size: 10px;
            margin: 8px 0 4px;
        }

        p {
            margin: 3px 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th,
        td {
            border: 1px solid #cbd3dc;
            padding: 5px;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: #f3f5f7;
            color: #26384a;
            font-weight: bold;
        }

        .header-table td {
            border: 0;
            padding: 0;
        }

        .muted {
            color: #5d6874;
        }

        .label {
            color: #4a5662;
            font-weight: bold;
        }

        .equipment-block {
            page-break-inside: avoid;
            break-inside: avoid;
            margin-top: 12px;
        }

        .equipment-title {
            background: #17365d;
            color: #fff;
            font-size: 11px;
            font-weight: bold;
            padding: 6px;
        }

        .amount {
            text-align: right;
            white-space: nowrap;
        }

        .empty {
            border: 1px solid #cbd3dc;
            color: #5d6874;
            padding: 8px;
        }
    </style>
</head>
<body>
@php
    $customerName = data_get($order, 'customer.trade_name')
        ?: data_get($order, 'customer.legal_name')
        ?: 'Sin cliente';
    $technicianName = data_get($order, 'technician.name') ?: 'Sin técnico asignado';

    $formatDate = static function ($value): string {
        return $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    };

    $formatDay = static function ($value): string {
        return $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : '—';
    };

    $formatMoney = static function ($value): string {
        return '$' . number_format((float) ($value ?? 0), 2);
    };

    $translate = static function ($value, string $group) use ($labels): string {
        if ($value === null || $value === '') {
            return '—';
        }

        return $labels[$group][strtolower((string) $value)] ?? (string) $value;
    };

    $formatArray = static function ($value): string {
        if (!is_array($value)) {
            return '—';
        }

        $items = array_filter($value, static function ($item): bool {
            return is_scalar($item) && trim((string) $item) !== '';
        });

        return $items ? implode(', ', array_map('strval', $items)) : '—';
    };
@endphp

<table class="header-table">
    <tr>
        <td>
            <h1>Orden de servicio</h1>
            <p class="muted">Folio: <strong>{{ $order->order_number ?: '—' }}</strong></p>
        </td>
        <td class="amount">
            <p><span class="label">Estatus:</span> {{ $translate($order->status, 'order_status') }}</p>
            <p><span class="label">Fecha de recepción:</span> {{ $formatDate($order->received_at) }}</p>
        </td>
    </tr>
</table>

<h2>Datos de la orden</h2>
<table>
    <tr>
        <th>Cliente</th>
        <td>{{ $customerName }}</td>
        <th>Técnico responsable</th>
        <td>{{ $technicianName }}</td>
    </tr>
    <tr>
        <th>Tipo de servicio</th>
        <td>{{ $order->service_type ?: '—' }}</td>
        <th>Prioridad</th>
        <td>{{ $translate($order->priority, 'priority') }}</td>
    </tr>
    <tr>
        <th>Promesa de entrega</th>
        <td>{{ $formatDate($order->promised_at) }}</td>
        <th>Días de garantía</th>
        <td>{{ $order->warranty_days ?? '—' }}</td>
    </tr>
</table>

<h2>Resumen de importes</h2>
<table>
    <tr>
        <th>Subtotal</th>
        <th>Impuestos</th>
        <th>Total</th>
        <th>Pagado</th>
        <th>Saldo</th>
    </tr>
    <tr>
        <td class="amount">{{ $formatMoney($order->subtotal) }}</td>
        <td class="amount">{{ $formatMoney($order->tax_amount) }}</td>
        <td class="amount">{{ $formatMoney($order->total) }}</td>
        <td class="amount">{{ $formatMoney($order->amount_paid) }}</td>
        <td class="amount">{{ $formatMoney($order->balance_due) }}</td>
    </tr>
</table>

<h2>Equipos y diagnóstico</h2>
@if ($order->assets->isEmpty())
    <p class="empty">Sin equipos vinculados</p>
@else
    @foreach ($order->assets as $asset)
        @php
            $customerAsset = $asset->customerAsset;
            $diagnostic = $asset->diagnostic;
            $tests = $diagnostic ? $diagnostic->tests : collect();
        @endphp
        <div class="equipment-block">
            <div class="equipment-title">
                {{ data_get($customerAsset, 'name') ?: 'Equipo sin nombre registrado' }}
                @if (data_get($customerAsset, 'serial_number'))
                    — Serie: {{ data_get($customerAsset, 'serial_number') }}
                @endif
            </div>

            <table>
                <tr>
                    <th>Estatus del equipo</th>
                    <td>{{ $translate($asset->status, 'asset_status') }}</td>
                    <th>Fecha de recepción</th>
                    <td>{{ $formatDate($asset->received_at) }}</td>
                </tr>
                <tr>
                    <th>Problema reportado</th>
                    <td>{{ $asset->reported_problem ?: '—' }}</td>
                    <th>Servicio solicitado</th>
                    <td>{{ $asset->requested_service ?: '—' }}</td>
                </tr>
                <tr>
                    <th>Condición física</th>
                    <td>{{ $asset->physical_condition ?: '—' }}</td>
                    <th>Notas de recepción</th>
                    <td>{{ $asset->reception_notes ?: '—' }}</td>
                </tr>
                <tr>
                    <th>Accesorios</th>
                    <td colspan="3">{{ $formatArray($asset->accessories) }}</td>
                </tr>
            </table>

            <h3>Diagnóstico</h3>
            @if (!$diagnostic)
                <p class="empty">Sin diagnóstico registrado</p>
                <h3>Pruebas del diagnóstico</h3>
                <p class="empty">Sin pruebas registradas</p>
            @else
                <table>
                    <tr>
                        <th>Diagnóstico</th>
                        <td>{{ $diagnostic->diagnosis_text ?: '—' }}</td>
                        <th>Resultado</th>
                        <td>{{ $translate($diagnostic->result_code, 'result') }}</td>
                    </tr>
                    <tr>
                        <th>Severidad</th>
                        <td>{{ $translate($diagnostic->severity, 'severity') }}</td>
                        <th>Tipo de causa</th>
                        <td>{{ $translate($diagnostic->cause_type, 'cause_type') }}</td>
                    </tr>
                    <tr>
                        <th>Causa</th>
                        <td>{{ $diagnostic->cause_text ?: '—' }}</td>
                        <th>Componentes afectados</th>
                        <td>{{ $formatArray($diagnostic->affected_components) }}</td>
                    </tr>
                    <tr>
                        <th>Solución recomendada</th>
                        <td>{{ $diagnostic->recommended_solution ?: '—' }}</td>
                        <th>Riesgos u observaciones</th>
                        <td>{{ $diagnostic->risks_notes ?: '—' }}</td>
                    </tr>
                    <tr>
                        <th>Fecha del diagnóstico</th>
                        <td>{{ $formatDate($diagnostic->diagnosed_at) }}</td>
                        <th>Técnico que diagnosticó</th>
                        <td>{{ data_get($diagnostic, 'user.name') ?: 'Sin técnico registrado' }}</td>
                    </tr>
                </table>

                <h3>Pruebas del diagnóstico</h3>
                @if ($tests->isEmpty())
                    <p class="empty">Sin pruebas registradas</p>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th>Prueba</th>
                                <th>Herramienta</th>
                                <th>Resultado</th>
                                <th>Estatus</th>
                                <th>Notas</th>
                                <th>Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tests as $test)
                                <tr>
                                    <td>{{ $test->test_name ?: '—' }}</td>
                                    <td>{{ $test->tool_used ?: '—' }}</td>
                                    <td>{{ $translate($test->result, 'result') }}</td>
                                    <td>{{ $translate($test->status, 'test_status') }}</td>
                                    <td>{{ $test->notes ?: '—' }}</td>
                                    <td>{{ $formatDate($test->performed_at) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @endif
        </div>
    @endforeach
@endif

{{-- Licencias y renovaciones: fuera de los ciclos de equipos, una sola vez --}}
@if ($order->licenses->isNotEmpty())
    <h2>Licencias de la orden</h2>
    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th>Equipo asignado</th>
                <th>Activación</th>
                <th>Vencimiento</th>
                <th>Estatus</th>
                <th>Clave</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->licenses as $license)
                <tr>
                    <td>{{ trim($license->product_name . ' ' . $license->version) ?: '—' }}</td>
                    <td>{{ $license->assigned_equipment ?: '—' }}</td>
                    <td>{{ $formatDay($license->activation_date) }}</td>
                    <td>{{ $formatDay($license->expiration_date) }}</td>
                    <td>{{ $translate($license->status, 'license_status') }}</td>
                    <td>{{ $license->license_key_last_five ? '••••• ' . $license->license_key_last_five : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($order->licenseRenewals->isNotEmpty())
    <h2>Renovaciones realizadas en esta orden</h2>
    <table>
        <thead>
            <tr>
                <th>Licencia</th>
                <th>Vigencia anterior</th>
                <th>Nueva vigencia</th>
                <th>Costo</th>
                <th>Fecha de renovación</th>
                <th>Registró</th>
                <th>Notas</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->licenseRenewals as $renewal)
                <tr>
                    <td>{{ data_get($renewal, 'license.product_name') ?: '—' }}</td>
                    <td>{{ $formatDay($renewal->previous_expiration_date) }}</td>
                    <td>{{ $formatDay($renewal->new_expiration_date) }}</td>
                    <td class="amount">{{ $formatMoney($renewal->renewal_cost) }}</td>
                    <td>{{ $formatDate($renewal->renewed_at) }}</td>
                    <td>{{ data_get($renewal, 'creator.name') ?: '—' }}</td>
                    <td>{{ $renewal->notes ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
</body>
</html>