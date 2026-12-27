<?php
require_once __DIR__ . '/../../config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: /sistema_tic/login.php");
    exit();
}

$mensaje = $_GET['mensaje'] ?? '';
$actas = [];

try {
    $sql = "SELECT E.EquipoID, E.CodigoPatrimonial, E.NumeroSerie, E.Marca, E.Modelo, E.Estado,
                   A.NombreArea AS AreaAsignada,
                   (SELECT TOP 1 ASG.AsignacionID FROM dbo.Asignaciones ASG WHERE ASG.EquipoID = E.EquipoID ORDER BY ASG.AsignacionID DESC) AS UltimaAsignacionID,
                   (SELECT TOP 1 AE.CodigoActa FROM dbo.Asignaciones ASG INNER JOIN dbo.ActasEntrega AE ON ASG.AsignacionID = AE.AsignacionID WHERE ASG.EquipoID = E.EquipoID ORDER BY ASG.AsignacionID DESC) AS CodigoActa,
                   (SELECT TOP 1 AE.RutaPDF FROM dbo.Asignaciones ASG INNER JOIN dbo.ActasEntrega AE ON ASG.AsignacionID = AE.AsignacionID WHERE ASG.EquipoID = E.EquipoID ORDER BY ASG.AsignacionID DESC) AS RutaPDF
            FROM dbo.Equipos E
            LEFT JOIN dbo.Areas A ON E.AreaID = A.AreaID
            ORDER BY E.EquipoID DESC";
    $actas = $conn->query($sql)->fetchAll();
} catch (Throwable $e) {
    $errorSQL = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actas de Entrega y Devolución - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-file-earmark-text text-primary me-1"></i> Gestión de Actas</h4>
                    <small class="text-muted">Control de actas de entrega, impresión, carga de documentos firmados y devoluciones</small>
                </div>
                <a href="asignar.php" class="btn btn-success fw-semibold shadow-sm">
                    <i class="bi bi-plus-circle me-1"></i> Nueva Asignación (Acta)
                </a>
            </div>

            <?php if ($mensaje === 'asignado_exito'): ?>
                <div class="alert alert-success alert-dismissible fade show py-2 small shadow-sm">
                    Asignación y Acta de Entrega registradas correctamente.
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($mensaje === 'devuelto_exito'): ?>
                <div class="alert alert-info alert-dismissible fade show py-2 small shadow-sm">
                    Devolución registrada correctamente. El equipo volvió a estado Disponible.
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 60px;">N.°</th>
                                    <th>Área Asignada</th>
                                    <th>Acta / Cód.</th>
                                    <th>Equipo</th>
                                    <th>Estado</th>
                                    <th class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($actas)): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-4">No hay equipos o actas registradas.</td></tr>
                                <?php else: $n = 1; foreach ($actas as $a): ?>
                                    <tr>
                                        <td class="text-center fw-bold"><?= $n++ ?></td>
                                        <td><?= htmlspecialchars($a['AreaAsignada'] ?? 'Sin área') ?></td>
                                        <td>
                                            <?php if (!empty($a['CodigoActa'])): ?>
                                                <span class="badge bg-primary"><?= htmlspecialchars($a['CodigoActa']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">Sin acta</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= htmlspecialchars($a['Marca'] . ' ' . $a['Modelo']) ?></strong><br>
                                            <small class="text-muted">Serie: <?= htmlspecialchars($a['NumeroSerie'] ?: '-') ?> | Cód: <?= htmlspecialchars($a['CodigoPatrimonial'] ?: 'S/C') ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?= ($a['Estado'] === 'Disponible' ? 'success' : ($a['Estado'] === 'Asignado' ? 'warning text-dark' : 'danger')) ?>">
                                                <?= htmlspecialchars($a['Estado']) ?>
                                            </span>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <div class="btn-group" role="group">
                                                <?php if (!empty($a['UltimaAsignacionID'])): ?>
                                                    <a href="ver_acta.php?id=<?= $a['UltimaAsignacionID'] ?>" target="_blank" class="btn btn-sm btn-outline-dark" title="Imprimir Acta">
                                                        <i class="bi bi-printer"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-sm btn-outline-success" title="Subir Acta Firmada" data-bs-toggle="modal" data-bs-target="#modalSubir<?= $a['EquipoID'] ?>">
                                                        <i class="bi bi-upload"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if (!empty($a['RutaPDF'])): ?>
                                                    <a href="<?= htmlspecialchars($a['RutaPDF']) ?>" target="_blank" class="btn btn-sm btn-outline-danger" title="Ver PDF Firmado">
                                                        <i class="bi bi-file-earmark-pdf"></i>
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($a['Estado'] === 'Asignado'): ?>
                                                    <a href="devolver.php?id=<?= $a['EquipoID'] ?>" class="btn btn-sm btn-outline-danger" title="Registrar Devolución">
                                                        <i class="bi bi-box-arrow-in-left"></i> Devolver
                                                    </a>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (!empty($a['UltimaAsignacionID'])): ?>
                                                <div class="modal fade" id="modalSubir<?= $a['EquipoID'] ?>" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog">
                                                        <form action="subir_acta_firmada.php" method="POST" enctype="multipart/form-data" class="modal-content text-start">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-arrow-up me-1"></i> Subir Acta Firmada</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <input type="hidden" name="asignacion_id" value="<?= $a['UltimaAsignacionID'] ?>">
                                                                <p class="small text-muted">Seleccione el PDF o imagen escaneada del acta firmada:</p>
                                                                <input type="file" name="acta_firmada" class="form-control" accept=".pdf,.jpg,.png" required>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                                                                <button type="submit" class="btn btn-success btn-sm fw-bold">Guardar</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>