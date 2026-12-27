<?php
require_once __DIR__ . '/../../config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: /sistema_tic/login.php");
    exit();
}

$mensaje = '';
$tipoAlerta = 'success';
$uploadDir = __DIR__ . '/../../uploads/digitalizacion/';

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear') {
    $fecha   = trim($_POST['fecha'] ?? date('Y-m-d'));
    $areaId  = (int)($_POST['area_id'] ?? 0);
    $folio   = trim($_POST['nombre_folio'] ?? '');
    $archivo = trim($_POST['nombre_archivo'] ?? '');
    $hojas   = (int)($_POST['cantidad_hojas'] ?? 0);
    $estado  = trim($_POST['estado_avance'] ?? 'Completado');
    $coment  = trim($_POST['comentarios'] ?? '');
    $rutaPDF = null;

    if ($areaId <= 0 || $folio === '' || $archivo === '') {
        $mensaje = 'Complete el área de procedencia, nombre de folio y nombre de archivo.';
        $tipoAlerta = 'danger';
    } else {
        try {
            if (!empty($_FILES['archivo_pdf']['name']) && $_FILES['archivo_pdf']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['archivo_pdf']['name'], PATHINFO_EXTENSION));
                if ($ext !== 'pdf') {
                    throw new Exception('Solo se permiten archivos en formato PDF.');
                }
                $nombreSeguro = 'DIG_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';
                if (move_uploaded_file($_FILES['archivo_pdf']['tmp_name'], $uploadDir . $nombreSeguro)) {
                    $rutaPDF = '/sistema_tic/uploads/digitalizacion/' . $nombreSeguro;
                }
            }

            $sql = "INSERT INTO dbo.Digitalizacion_Bitacora
                    (Fecha, AreaID, NombreFolio, NombreArchivo, CantidadHojas, EstadoAvance, Comentarios, RutaPDF)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $conn->prepare($sql)->execute([
                $fecha, $areaId, $folio, $archivo, $hojas, $estado,
                $coment !== '' ? $coment : null,
                $rutaPDF
            ]);
            $mensaje = 'Registro de digitalización guardado correctamente.';
        } catch (Throwable $e) {
            $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
            $tipoAlerta = 'danger';
        }
    }
}

$areas = [];
try {
    $areas = $conn->query("SELECT AreaID, NombreArea FROM dbo.Areas ORDER BY NombreArea ASC")->fetchAll();
} catch (Throwable $e) {}

$busqueda = trim($_GET['q'] ?? '');
$filtroEstado = trim($_GET['estado'] ?? '');

$kpiRegistros = 0; $kpiHojas = 0; $kpiCompletados = 0; $kpiConPDF = 0;
try {
    $k = $conn->query("
        SELECT COUNT(*) AS TotalReg,
               ISNULL(SUM(CantidadHojas), 0) AS TotalHojas,
               SUM(CASE WHEN EstadoAvance = 'Completado' THEN 1 ELSE 0 END) AS Comp,
               SUM(CASE WHEN RutaPDF IS NOT NULL THEN 1 ELSE 0 END) AS ConPDF
        FROM dbo.Digitalizacion_Bitacora
    ")->fetch();
    if ($k) {
        $kpiRegistros   = (int)$k['TotalReg'];
        $kpiHojas       = (int)$k['TotalHojas'];
        $kpiCompletados = (int)$k['Comp'];
        $kpiConPDF      = (int)$k['ConPDF'];
    }
} catch (Throwable $e) {}

$registros = [];
try {
    $where = []; $params = [];
    if ($filtroEstado !== '' && in_array($filtroEstado, ['Completado', 'En Proceso', 'Observado'], true)) {
        $where[] = "D.EstadoAvance = ?";
        $params[] = $filtroEstado;
    }
    if ($busqueda !== '') {
        $where[] = "(D.NombreFolio LIKE ? OR D.NombreArchivo LIKE ? OR D.Comentarios LIKE ? OR A.NombreArea LIKE ?)";
        $like = '%' . $busqueda . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $sql = "SELECT D.*, CONVERT(VARCHAR(10), D.Fecha, 120) AS FechaFmt, A.NombreArea
            FROM dbo.Digitalizacion_Bitacora D
            LEFT JOIN dbo.Areas A ON D.AreaID = A.AreaID";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY D.RegistroID DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $registros = $stmt->fetchAll();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digitalización - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-folder-check text-primary me-1"></i> Bitácora de Control de Digitalización</h4>
                    <small class="text-muted">Registro de folios, hojas escaneadas y archivos PDF por área</small>
                </div>
                <button class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevoRegistro">
                    <i class="bi bi-plus-circle me-1"></i> Nuevo Registro
                </button>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipoAlerta ?> alert-dismissible fade show py-2 small shadow-sm">
                    <?= $mensaje ?><button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-dark border-4"><div class="card-body py-3"><div class="text-muted small">Registros</div><h4 class="fw-bold mb-0"><?= number_format($kpiRegistros) ?></h4></div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-primary border-4"><div class="card-body py-3"><div class="text-muted small">Hojas / Folios Digitalizados</div><h4 class="fw-bold text-primary mb-0"><?= number_format($kpiHojas) ?></h4></div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-success border-4"><div class="card-body py-3"><div class="text-muted small">Completados</div><h4 class="fw-bold text-success mb-0"><?= number_format($kpiCompletados) ?></h4></div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-info border-4"><div class="card-body py-3"><div class="text-muted small">Con PDF Adjunto</div><h4 class="fw-bold text-info mb-0"><?= number_format($kpiConPDF) ?></h4></div></div></div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5"><input type="text" name="q" class="form-control form-control-sm" placeholder="Buscar por área, folio, archivo u observación..." value="<?= htmlspecialchars($busqueda) ?>"></div>
                        <div class="col-md-3">
                            <select name="estado" class="form-select form-select-sm">
                                <option value="">Todos los estados</option>
                                <option value="Completado" <?= $filtroEstado === 'Completado' ? 'selected' : '' ?>>Completado</option>
                                <option value="En Proceso" <?= $filtroEstado === 'En Proceso' ? 'selected' : '' ?>>En Proceso</option>
                                <option value="Observado" <?= $filtroEstado === 'Observado' ? 'selected' : '' ?>>Observado</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                            <a href="index.php" class="btn btn-sm btn-outline-secondary">Limpiar</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-dark">
                                <tr>
                                    <th>N.°</th>
                                    <th>Fecha</th>
                                    <th>Área Procedencia</th>
                                    <th>Nombre de Folio</th>
                                    <th>Nombre de Archivo</th>
                                    <th class="text-center">Cant. Hojas</th>
                                    <th>Estado</th>
                                    <th class="text-center">PDF</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($registros)): ?>
                                    <tr><td colspan="8" class="text-center text-muted py-4">No hay registros de digitalización todavía.</td></tr>
                                <?php else: $n = 1; foreach ($registros as $r):
                                    $badge = 'bg-success';
                                    if ($r['EstadoAvance'] === 'En Proceso') $badge = 'bg-primary';
                                    if ($r['EstadoAvance'] === 'Observado')  $badge = 'bg-warning text-dark';
                                ?>
                                    <tr>
                                        <td class="fw-bold"><?= $n++ ?></td>
                                        <td><?= htmlspecialchars($r['FechaFmt']) ?></td>
                                        <td><?= htmlspecialchars($r['NombreArea'] ?? 'Sin área') ?></td>
                                        <td class="fw-semibold"><?= htmlspecialchars($r['NombreFolio']) ?></td>
                                        <td><?= nl2br(htmlspecialchars($r['NombreArchivo'])) ?></td>
                                        <td class="text-center fw-bold"><?= number_format((int)$r['CantidadHojas']) ?></td>
                                        <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($r['EstadoAvance']) ?></span></td>
                                        <td class="text-center">
                                            <?php if (!empty($r['RutaPDF'])): ?>
                                                <a href="<?= htmlspecialchars($r['RutaPDF']) ?>" target="_blank" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf"></i> Ver</a>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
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

    <!-- Modal Nuevo Registro Digitalización -->
    <div class="modal fade" id="modalNuevoRegistro" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form method="POST" enctype="multipart/form-data" class="modal-content">
                <input type="hidden" name="accion" value="crear">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Nuevo Registro de Digitalización</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label small fw-bold">Fecha *</label><input type="date" name="fecha" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-md-8"><label class="form-label small fw-bold">Área de Procedencia *</label><select name="area_id" class="form-select" required><option value="">Seleccione...</option><?php foreach ($areas as $a): ?><option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Nombre de Folio *</label><input type="text" name="nombre_folio" class="form-control" placeholder="Ej: BOLETA DE PAGO 2006" required></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Cant. de Hojas *</label><input type="number" name="cantidad_hojas" class="form-control" min="0" value="0" required></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Estado</label><select name="estado_avance" class="form-select"><option>Completado</option><option>En Proceso</option><option>Observado</option></select></div>
                        <div class="col-12"><label class="form-label small fw-bold">Nombre de Archivo *</label><textarea name="nombre_archivo" class="form-control" rows="2" placeholder="Ej: BOLETAS DE PAGO-NOVIEMBRE 2006" required></textarea></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Archivo PDF (Opcional)</label><input type="file" name="archivo_pdf" class="form-control" accept=".pdf"></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Comentarios / Observaciones</label><textarea name="comentarios" class="form-control" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i> Guardar Registro</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>