<?php
require_once __DIR__ . '/../../config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: /sistema_tic/login.php");
    exit();
}

$mensaje = '';
$tipoAlerta = 'success';

// Procesar acciones POST (Crear Ticket / Actualizar Atención)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $areaId      = (int)($_POST['area_id'] ?? 0);
        $solicitante = trim($_POST['solicitante'] ?? '');
        $tipo        = trim($_POST['tipo_incidencia'] ?? 'Otros');
        $prioridad   = trim($_POST['prioridad'] ?? 'Media');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $tecnico     = trim($_POST['tecnico'] ?? '');

        if ($areaId <= 0 || $solicitante === '' || $descripcion === '') {
            $mensaje = 'Complete el área, el solicitante y la descripción del incidente.';
            $tipoAlerta = 'danger';
        } else {
            try {
                // Generar correlativo HD-2026-XXXX
                $anio = date('Y');
                $stmtMax = $conn->query("SELECT ISNULL(MAX(TicketID), 0) + 1 FROM dbo.Helpdesk_Tickets");
                $siguiente = (int)$stmtMax->fetchColumn();
                $codigoTicket = 'HD-' . $anio . '-' . str_pad((string)$siguiente, 4, '0', STR_PAD_LEFT);

                $sql = "INSERT INTO dbo.Helpdesk_Tickets
                        (CodigoTicket, AreaID, SolicitanteNombre, TipoIncidencia, Descripcion, Prioridad, TecnicoAsignado, Estado)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'Abierto')";
                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    $codigoTicket,
                    $areaId,
                    $solicitante,
                    $tipo,
                    $descripcion,
                    $prioridad,
                    $tecnico !== '' ? $tecnico : null
                ]);

                $mensaje = "Ticket <strong>{$codigoTicket}</strong> registrado correctamente.";
                $tipoAlerta = 'success';
            } catch (Throwable $e) {
                $mensaje = 'Error al registrar el ticket: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'actualizar') {
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $estado   = trim($_POST['estado'] ?? 'Abierto');
        $tecnico  = trim($_POST['tecnico'] ?? '');
        $solucion = trim($_POST['solucion'] ?? '');

        if ($ticketId > 0) {
            try {
                if ($estado === 'Cerrado') {
                    $sql = "UPDATE dbo.Helpdesk_Tickets
                            SET Estado = ?, TecnicoAsignado = ?, Solucion = ?, FechaCierre = GETDATE()
                            WHERE TicketID = ?";
                } else {
                    $sql = "UPDATE dbo.Helpdesk_Tickets
                            SET Estado = ?, TecnicoAsignado = ?, Solucion = ?, FechaCierre = NULL
                            WHERE TicketID = ?";
                }
                $stmt = $conn->prepare($sql);
                $stmt->execute([$estado, $tecnico !== '' ? $tecnico : null, $solucion !== '' ? $solucion : null, $ticketId]);

                $mensaje = 'Atención del ticket actualizada correctamente.';
                $tipoAlerta = 'success';
            } catch (Throwable $e) {
                $mensaje = 'Error al actualizar el ticket: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    }
}

// Cargar Áreas para el selector
$areas = [];
try {
    $areas = $conn->query("SELECT AreaID, NombreArea FROM dbo.Areas ORDER BY NombreArea ASC")->fetchAll();
} catch (Throwable $e) {}

// Filtros GET
$filtroEstado = trim($_GET['estado'] ?? '');
$busqueda     = trim($_GET['q'] ?? '');

// KPIs
$kpiTotal = 0; $kpiAbiertos = 0; $kpiProceso = 0; $kpiCerrados = 0;
try {
    $stmtKpi = $conn->query("
        SELECT
            COUNT(*) AS Total,
            SUM(CASE WHEN Estado = 'Abierto' THEN 1 ELSE 0 END) AS Abiertos,
            SUM(CASE WHEN Estado = 'En Proceso' THEN 1 ELSE 0 END) AS EnProceso,
            SUM(CASE WHEN Estado = 'Cerrado' THEN 1 ELSE 0 END) AS Cerrados
        FROM dbo.Helpdesk_Tickets
    ");
    $k = $stmtKpi->fetch();
    if ($k) {
        $kpiTotal    = (int)$k['Total'];
        $kpiAbiertos = (int)$k['Abiertos'];
        $kpiProceso  = (int)$k['EnProceso'];
        $kpiCerrados = (int)$k['Cerrados'];
    }
} catch (Throwable $e) {}

// Listado de Tickets
$tickets = [];
try {
    $where = [];
    $params = [];

    if ($filtroEstado !== '' && in_array($filtroEstado, ['Abierto', 'En Proceso', 'Cerrado'], true)) {
        $where[] = "T.Estado = ?";
        $params[] = $filtroEstado;
    }
    if ($busqueda !== '') {
        $where[] = "(T.CodigoTicket LIKE ? OR T.SolicitanteNombre LIKE ? OR T.Descripcion LIKE ? OR A.NombreArea LIKE ?)";
        $like = '%' . $busqueda . '%';
        array_push($params, $like, $like, $like, $like);
    }

    $sqlList = "SELECT T.TicketID, T.CodigoTicket, A.NombreArea, T.SolicitanteNombre, T.TipoIncidencia,
                       T.Descripcion, T.Prioridad, T.TecnicoAsignado, T.Solucion, T.Estado,
                       CONVERT(VARCHAR(16), T.FechaCreacion, 120) AS FechaCreacionFmt,
                       CONVERT(VARCHAR(16), T.FechaCierre, 120) AS FechaCierreFmt
                FROM dbo.Helpdesk_Tickets T
                LEFT JOIN dbo.Areas A ON T.AreaID = A.AreaID";

    if (!empty($where)) {
        $sqlList .= " WHERE " . implode(' AND ', $where);
    }
    $sqlList .= " ORDER BY T.TicketID DESC";

    $stmtList = $conn->prepare($sqlList);
    $stmtList->execute($params);
    $tickets = $stmtList->fetchAll();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Helpdesk - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">

            <!-- Cabecera -->
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-headset text-primary me-1"></i> Helpdesk — Soporte Técnico</h4>
                    <small class="text-muted">TIC</small>
                </div>
                <button class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevoTicket">
                    <i class="bi bi-plus-circle me-1"></i> Nuevo Ticket
                </button>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipoAlerta ?> alert-dismissible fade show py-2 small shadow-sm" role="alert">
                    <?= $mensaje ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Tarjetas KPI -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-dark border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Total Tickets</div>
                            <h4 class="fw-bold mb-0"><?= $kpiTotal ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-warning border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Abiertos</div>
                            <h4 class="fw-bold text-warning mb-0"><?= $kpiAbiertos ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-primary border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">En Proceso</div>
                            <h4 class="fw-bold text-primary mb-0"><?= $kpiProceso ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-success border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Cerrados</div>
                            <h4 class="fw-bold text-success mb-0"><?= $kpiCerrados ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtros y Buscador -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" name="q" class="form-control" placeholder="Buscar por código, solicitante, área o descripción..." value="<?= htmlspecialchars($busqueda) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select name="estado" class="form-select form-select-sm">
                                <option value="">Todos los estados</option>
                                <option value="Abierto" <?= $filtroEstado === 'Abierto' ? 'selected' : '' ?>>Abierto</option>
                                <option value="En Proceso" <?= $filtroEstado === 'En Proceso' ? 'selected' : '' ?>>En Proceso</option>
                                <option value="Cerrado" <?= $filtroEstado === 'Cerrado' ? 'selected' : '' ?>>Cerrado</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                            <a href="index.php" class="btn btn-sm btn-outline-secondary">Limpiar</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Tabla de Tickets -->
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-dark">
                                <tr>
                                    <th>Código</th>
                                    <th>Fecha</th>
                                    <th>Área</th>
                                    <th>Solicitante</th>
                                    <th>Tipo</th>
                                    <th>Prioridad</th>
                                    <th>Técnico</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($tickets)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-4">
                                            <i class="bi bi-inbox fs-3 d-block mb-1 opacity-50"></i>
                                            No hay tickets registrados con los filtros actuales.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($tickets as $t):
                                        $badgeEstado = 'bg-warning text-dark';
                                        if ($t['Estado'] === 'En Proceso') $badgeEstado = 'bg-primary';
                                        if ($t['Estado'] === 'Cerrado')    $badgeEstado = 'bg-success';

                                        $badgePrio = 'bg-secondary';
                                        if ($t['Prioridad'] === 'Alta')    $badgePrio = 'bg-danger';
                                        if ($t['Prioridad'] === 'Crítica') $badgePrio = 'bg-dark';
                                        if ($t['Prioridad'] === 'Media')   $badgePrio = 'bg-info text-dark';
                                    ?>
                                        <tr>
                                            <td class="fw-bold text-primary"><?= htmlspecialchars($t['CodigoTicket']) ?></td>
                                            <td class="text-muted"><?= htmlspecialchars($t['FechaCreacionFmt']) ?></td>
                                            <td><?= htmlspecialchars($t['NombreArea'] ?? 'Sin área') ?></td>
                                            <td><?= htmlspecialchars($t['SolicitanteNombre']) ?></td>
                                            <td><?= htmlspecialchars($t['TipoIncidencia']) ?></td>
                                            <td><span class="badge <?= $badgePrio ?>"><?= htmlspecialchars($t['Prioridad']) ?></span></td>
                                            <td><?= htmlspecialchars($t['TecnicoAsignado'] ?: 'Sin asignar') ?></td>
                                            <td><span class="badge <?= $badgeEstado ?>"><?= htmlspecialchars($t['Estado']) ?></span></td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-sm btn-outline-primary btn-atender"
                                                    data-bs-toggle="modal" data-bs-target="#modalAtenderTicket"
                                                    data-id="<?= $t['TicketID'] ?>"
                                                    data-codigo="<?= htmlspecialchars($t['CodigoTicket'], ENT_QUOTES) ?>"
                                                    data-descripcion="<?= htmlspecialchars($t['Descripcion'], ENT_QUOTES) ?>"
                                                    data-estado="<?= htmlspecialchars($t['Estado'], ENT_QUOTES) ?>"
                                                    data-tecnico="<?= htmlspecialchars($t['TecnicoAsignado'] ?? '', ENT_QUOTES) ?>"
                                                    data-solucion="<?= htmlspecialchars($t['Solucion'] ?? '', ENT_QUOTES) ?>">
                                                    <i class="bi bi-pencil-square me-1"></i> Atender
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Modal: Nuevo Ticket -->
    <div class="modal fade" id="modalNuevoTicket" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="crear">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Registrar Nuevo Ticket</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Área Operativa *</label>
                            <select name="area_id" class="form-select" required>
                                <option value="">Seleccione un área...</option>
                                <?php foreach ($areas as $a): ?>
                                    <option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nombre del Solicitante *</label>
                            <input type="text" name="solicitante" class="form-control" placeholder="Ej: Juan Pérez" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Tipo de Incidencia</label>
                            <select name="tipo_incidencia" class="form-select">
                                <option value="Hardware">Hardware</option>
                                <option value="Software">Software</option>
                                <option value="Red / Internet">Red / Internet</option>
                                <option value="Impresora / Escáner">Impresora / Escáner</option>
                                <option value="Otros">Otros</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Prioridad</label>
                            <select name="prioridad" class="form-select">
                                <option value="Baja">Baja</option>
                                <option value="Media" selected>Media</option>
                                <option value="Alta">Alta</option>
                                <option value="Crítica">Crítica</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Técnico Asignado</label>
                            <input type="text" name="tecnico" class="form-control" value="<?= htmlspecialchars($_SESSION['user_name'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Descripción del Problema *</label>
                            <textarea name="descripcion" class="form-control" rows="3" placeholder="Detalle el incidente o requerimiento..." required></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i> Guardar Ticket</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Atender / Actualizar Ticket -->
    <div class="modal fade" id="modalAtenderTicket" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="actualizar">
                <input type="hidden" name="ticket_id" id="atender_ticket_id">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-tools me-1"></i> Atender Ticket <span id="atender_codigo" class="text-info"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Descripción reportada:</label>
                        <div id="atender_descripcion" class="p-2 bg-light rounded border small"></div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Estado</label>
                            <select name="estado" id="atender_estado" class="form-select">
                                <option value="Abierto">Abierto</option>
                                <option value="En Proceso">En Proceso</option>
                                <option value="Cerrado">Cerrado</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Técnico Responsable</label>
                            <input type="text" name="tecnico" id="atender_tecnico" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Solución / Diagnóstico</label>
                            <textarea name="solucion" id="atender_solucion" class="form-control" rows="3" placeholder="Registre la solución aplicada..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-bold"><i class="bi bi-check2-circle me-1"></i> Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.btn-atender').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('atender_ticket_id').value = this.dataset.id;
                document.getElementById('atender_codigo').textContent = this.dataset.codigo;
                document.getElementById('atender_descripcion').textContent = this.dataset.descripcion;
                document.getElementById('atender_estado').value = this.dataset.estado;
                document.getElementById('atender_tecnico').value = this.dataset.tecnico;
                document.getElementById('atender_solucion').value = this.dataset.solucion;
            });
        });
    </script>
</body>
</html>