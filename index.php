<?php
require_once __DIR__ . '/config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Función segura para obtener conteos sin romper el dashboard si aún falta crear alguna tabla
function contarSeguro(PDO $conn, string $sql): int {
    try {
        return (int)$conn->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

$totalTicketsAbiertos = contarSeguro($conn, "SELECT COUNT(*) FROM dbo.Helpdesk_Tickets WHERE Estado <> 'Cerrado'");
$totalEquipos         = contarSeguro($conn, "SELECT COUNT(*) FROM dbo.Equipos");
$totalTonersMes       = contarSeguro($conn, "SELECT ISNULL(SUM(Cantidad), 0) FROM dbo.Impresoras_Consumo WHERE MONTH(FechaCambio) = MONTH(GETDATE()) AND YEAR(FechaCambio) = YEAR(GETDATE())");
$totalCCTV            = contarSeguro($conn, "SELECT COUNT(*) FROM dbo.CCTV_Incidentes WHERE MONTH(FechaIncidente) = MONTH(GETDATE()) AND YEAR(FechaIncidente) = YEAR(GETDATE())");
$totalHojasDigit      = contarSeguro($conn, "SELECT ISNULL(SUM(CantHojas), 0) FROM dbo.Digitalizacion_Bitacora WHERE MONTH(Fecha) = MONTH(GETDATE()) AND YEAR(Fecha) = YEAR(GETDATE())");

// Datos para gráfico 1: Consumo de tintas/tóner por área
$areasTonerLabels = [];
$areasTonerData   = [];
try {
    $stmt = $conn->query("
        SELECT TOP 6 A.NombreArea, SUM(C.Cantidad) AS Total
        FROM dbo.Impresoras_Consumo C
        INNER JOIN dbo.Impresoras I ON C.ImpresoraID = I.ImpresoraID
        INNER JOIN dbo.Areas A ON I.AreaID = A.AreaID
        GROUP BY A.NombreArea
        ORDER BY Total DESC
    ");
    while ($r = $stmt->fetch()) {
        $areasTonerLabels[] = $r['NombreArea'];
        $areasTonerData[]   = (int)$r['Total'];
    }
} catch (Throwable $e) {}

// Datos para gráfico 2: Estado de Tickets Helpdesk
$ticketsLabels = ['Abierto', 'En Proceso', 'Cerrado'];
$ticketsData   = [0, 0, 0];
try {
    $stmt = $conn->query("SELECT Estado, COUNT(*) AS Total FROM dbo.Helpdesk_Tickets GROUP BY Estado");
    while ($r = $stmt->fetch()) {
        $idx = array_search($r['Estado'], $ticketsLabels, true);
        if ($idx !== false) $ticketsData[$idx] = (int)$r['Total'];
    }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes Generales - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-speedometer2 text-primary me-1"></i> Reportes Generales</h4>
                    <small class="text-muted">Resumen ejecutivo mensual del Sistema TIC</small>
                </div>
                <span class="badge bg-white text-dark border px-3 py-2 shadow-sm">
                    <i class="bi bi-calendar3 me-1"></i> <?= date('d/m/Y') ?>
                </span>
            </div>

            <!-- Tarjetas KPI -->
            <div class="row g-3 mb-4">
                <div class="col-md-6 col-xl">
                    <div class="card border-0 shadow-sm h-100 border-start border-warning border-4">
                        <div class="card-body">
                            <div class="text-muted small">Tickets Pendientes</div>
                            <h3 class="fw-bold text-dark mb-0"><?= $totalTicketsAbiertos ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-xl">
                    <div class="card border-0 shadow-sm h-100 border-start border-primary border-4">
                        <div class="card-body">
                            <div class="text-muted small">Equipos Registrados</div>
                            <h3 class="fw-bold text-dark mb-0"><?= $totalEquipos ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-xl">
                    <div class="card border-0 shadow-sm h-100 border-start border-danger border-4">
                        <div class="card-body">
                            <div class="text-muted small">Tintas/Tóner (Mes)</div>
                            <h3 class="fw-bold text-dark mb-0"><?= $totalTonersMes ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-xl">
                    <div class="card border-0 shadow-sm h-100 border-start border-info border-4">
                        <div class="card-body">
                            <div class="text-muted small">Incidentes CCTV (Mes)</div>
                            <h3 class="fw-bold text-dark mb-0"><?= $totalCCTV ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-xl">
                    <div class="card border-0 shadow-sm h-100 border-start border-success border-4">
                        <div class="card-body">
                            <div class="text-muted small">Hojas Digitalizadas (Mes)</div>
                            <h3 class="fw-bold text-dark mb-0"><?= number_format($totalHojasDigit) ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Gráficos -->
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-printer text-danger me-1"></i> Áreas con Mayor Consumo de Tinta / Tóner</span>
                            <a href="impresoras.php" class="small text-decoration-none">Ver detalle</a>
                        </div>
                        <div class="card-body" style="height: 280px;">
                            <canvas id="chartToners"></canvas>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-headset text-primary me-1"></i> Estado de Tickets Helpdesk</span>
                            <a href="helpdesk.php" class="small text-decoration-none">Ver detalle</a>
                        </div>
                        <div class="card-body d-flex align-items-center justify-content-center" style="height: 280px;">
                            <canvas id="chartTickets"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script>
        new Chart(document.getElementById('chartToners'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($areasTonerLabels ?: ['Sin datos'], JSON_UNESCAPED_UNICODE) ?>,
                datasets: [{
                    label: 'Unidades consumidas',
                    data: <?= json_encode($areasTonerData ?: [0]) ?>,
                    backgroundColor: '#dc3545',
                    borderRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });

        new Chart(document.getElementById('chartTickets'), {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($ticketsLabels, JSON_UNESCAPED_UNICODE) ?>,
                datasets: [{
                    data: <?= json_encode($ticketsData) ?>,
                    backgroundColor: ['#ffc107', '#0d6efd', '#198754']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    </script>
</body>
</html>