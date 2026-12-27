<?php
require_once __DIR__ . '/../../config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: /sistema_tic/login.php");
    exit();
}

$mensaje = '';
$tipoAlerta = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $codigo = trim($_POST['codigo_camara'] ?? '');
        $areaId = (int)($_POST['area_id'] ?? 0);
        $ubic   = trim($_POST['ubicacion_exacta'] ?? '');
        $marca  = trim($_POST['marca_modelo'] ?? '');
        $tipo   = trim($_POST['tipo_camara'] ?? 'IP Domo');
        $ip     = trim($_POST['direccion_ip'] ?? '');
        $nvr    = trim($_POST['nvr_dvr'] ?? '');
        $estado = trim($_POST['estado'] ?? 'Operativa');
        $obs    = trim($_POST['observaciones'] ?? '');

        if ($codigo === '' || $areaId <= 0 || $ubic === '') {
            $mensaje = 'Complete el código, área y ubicación exacta de la cámara.';
            $tipoAlerta = 'danger';
        } else {
            try {
                $sql = "INSERT INTO dbo.CCTV_Camaras
                        (CodigoCamara, AreaID, UbicacionExacta, MarcaModelo, TipoCamara, DireccionIP, NVR_DVR, Estado, Observaciones)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $conn->prepare($sql)->execute([
                    $codigo, $areaId, $ubic,
                    $marca !== '' ? $marca : null,
                    $tipo,
                    $ip !== '' ? $ip : null,
                    $nvr !== '' ? $nvr : null,
                    $estado,
                    $obs !== '' ? $obs : null
                ]);
                $mensaje = "Cámara <strong>" . htmlspecialchars($codigo) . "</strong> registrada correctamente.";
            } catch (Throwable $e) {
                $mensaje = 'Error al registrar cámara: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'actualizar') {
        $id     = (int)($_POST['camara_id'] ?? 0);
        $areaId = (int)($_POST['area_id'] ?? 0);
        $ubic   = trim($_POST['ubicacion_exacta'] ?? '');
        $ip     = trim($_POST['direccion_ip'] ?? '');
        $nvr    = trim($_POST['nvr_dvr'] ?? '');
        $estado = trim($_POST['estado'] ?? 'Operativa');
        $obs    = trim($_POST['observaciones'] ?? '');

        if ($id > 0 && $areaId > 0) {
            try {
                $sql = "UPDATE dbo.CCTV_Camaras
                        SET AreaID = ?, UbicacionExacta = ?, DireccionIP = ?, NVR_DVR = ?, Estado = ?, Observaciones = ?, FechaActualizacion = GETDATE()
                        WHERE CamaraID = ?";
                $conn->prepare($sql)->execute([
                    $areaId, $ubic,
                    $ip !== '' ? $ip : null,
                    $nvr !== '' ? $nvr : null,
                    $estado,
                    $obs !== '' ? $obs : null,
                    $id
                ]);
                $mensaje = 'Estado de la cámara actualizado correctamente.';
            } catch (Throwable $e) {
                $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    }
}

$areas = [];
try {
    $areas = $conn->query("SELECT AreaID, NombreArea FROM dbo.Areas ORDER BY NombreArea ASC")->fetchAll();
} catch (Throwable $e) {}

$filtroEstado = trim($_GET['estado'] ?? '');
$busqueda     = trim($_GET['q'] ?? '');

$kpiTotal = 0; $kpiOp = 0; $kpiMant = 0; $kpiOff = 0;
try {
    $k = $conn->query("
        SELECT COUNT(*) AS Total,
               SUM(CASE WHEN Estado = 'Operativa' THEN 1 ELSE 0 END) AS Op,
               SUM(CASE WHEN Estado = 'Mantenimiento' THEN 1 ELSE 0 END) AS Mant,
               SUM(CASE WHEN Estado IN ('Offline', 'Dañada') THEN 1 ELSE 0 END) AS Offl
        FROM dbo.CCTV_Camaras
    ")->fetch();
    if ($k) {
        $kpiTotal = (int)$k['Total'];
        $kpiOp    = (int)$k['Op'];
        $kpiMant  = (int)$k['Mant'];
        $kpiOff   = (int)$k['Offl'];
    }
} catch (Throwable $e) {}

$camaras = [];
try {
    $where = []; $params = [];
    if ($filtroEstado !== '' && in_array($filtroEstado, ['Operativa', 'Mantenimiento', 'Offline', 'Dañada'], true)) {
        $where[] = "C.Estado = ?";
        $params[] = $filtroEstado;
    }
    if ($busqueda !== '') {
        $where[] = "(C.CodigoCamara LIKE ? OR C.UbicacionExacta LIKE ? OR C.DireccionIP LIKE ? OR C.NVR_DVR LIKE ? OR A.NombreArea LIKE ?)";
        $like = '%' . $busqueda . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $sql = "SELECT C.*, A.NombreArea FROM dbo.CCTV_Camaras C LEFT JOIN dbo.Areas A ON C.AreaID = A.AreaID";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY C.CamaraID DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $camaras = $stmt->fetchAll();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CCTV - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-camera-video text-primary me-1"></i> Control de CCTV y Cámaras</h4>
                    <small class="text-muted">Monitoreo de cámaras de seguridad, IPs, grabadores NVR/DVR y estado</small>
                </div>
                <button class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevaCamara">
                    <i class="bi bi-plus-circle me-1"></i> Nueva Cámara
                </button>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipoAlerta ?> alert-dismissible fade show py-2 small shadow-sm">
                    <?= $mensaje ?><button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-dark border-4"><div class="card-body py-3"><div class="text-muted small">Total Cámaras</div><h4 class="fw-bold mb-0"><?= $kpiTotal ?></h4></div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-success border-4"><div class="card-body py-3"><div class="text-muted small">Operativas</div><h4 class="fw-bold text-success mb-0"><?= $kpiOp ?></h4></div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-warning border-4"><div class="card-body py-3"><div class="text-muted small">Mantenimiento</div><h4 class="fw-bold text-warning mb-0"><?= $kpiMant ?></h4></div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm border-start border-danger border-4"><div class="card-body py-3"><div class="text-muted small">Offline / Dañadas</div><h4 class="fw-bold text-danger mb-0"><?= $kpiOff ?></h4></div></div></div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input type="text" name="q" class="form-control form-control-sm" placeholder="Buscar por código, ubicación, IP, NVR o área..." value="<?= htmlspecialchars($busqueda) ?>">
                        </div>
                        <div class="col-md-3">
                            <select name="estado" class="form-select form-select-sm">
                                <option value="">Todos los estados</option>
                                <option value="Operativa" <?= $filtroEstado === 'Operativa' ? 'selected' : '' ?>>Operativa</option>
                                <option value="Mantenimiento" <?= $filtroEstado === 'Mantenimiento' ? 'selected' : '' ?>>Mantenimiento</option>
                                <option value="Offline" <?= $filtroEstado === 'Offline' ? 'selected' : '' ?>>Offline</option>
                                <option value="Dañada" <?= $filtroEstado === 'Dañada' ? 'selected' : '' ?>>Dañada</option>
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
                                    <th>Código</th>
                                    <th>Área</th>
                                    <th>Ubicación Exacta</th>
                                    <th>Tipo</th>
                                    <th>IP</th>
                                    <th>NVR / DVR</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($camaras)): ?>
                                    <tr><td colspan="8" class="text-center text-muted py-4">No hay cámaras registradas.</td></tr>
                                <?php else: foreach ($camaras as $c):
                                    $badge = 'bg-success';
                                    if ($c['Estado'] === 'Mantenimiento') $badge = 'bg-warning text-dark';
                                    if ($c['Estado'] === 'Offline' || $c['Estado'] === 'Dañada') $badge = 'bg-danger';
                                ?>
                                    <tr>
                                        <td class="fw-bold text-primary"><?= htmlspecialchars($c['CodigoCamara']) ?></td>
                                        <td><?= htmlspecialchars($c['NombreArea'] ?? 'Sin área') ?></td>
                                        <td><?= htmlspecialchars($c['UbicacionExacta']) ?></td>
                                        <td><?= htmlspecialchars($c['TipoCamara']) ?></td>
                                        <td><code><?= htmlspecialchars($c['DireccionIP'] ?: '-') ?></code></td>
                                        <td><?= htmlspecialchars($c['NVR_DVR'] ?: '-') ?></td>
                                        <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($c['Estado']) ?></span></td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-cam"
                                                data-bs-toggle="modal" data-bs-target="#modalEditarCamara"
                                                data-id="<?= $c['CamaraID'] ?>"
                                                data-codigo="<?= htmlspecialchars($c['CodigoCamara'], ENT_QUOTES) ?>"
                                                data-area="<?= $c['AreaID'] ?>"
                                                data-ubic="<?= htmlspecialchars($c['UbicacionExacta'], ENT_QUOTES) ?>"
                                                data-ip="<?= htmlspecialchars($c['DireccionIP'] ?? '', ENT_QUOTES) ?>"
                                                data-nvr="<?= htmlspecialchars($c['NVR_DVR'] ?? '', ENT_QUOTES) ?>"
                                                data-estado="<?= htmlspecialchars($c['Estado'], ENT_QUOTES) ?>"
                                                data-obs="<?= htmlspecialchars($c['Observaciones'] ?? '', ENT_QUOTES) ?>">
                                                <i class="bi bi-pencil-square me-1"></i> Gestionar
                                            </button>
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

    <!-- Modal Nueva Cámara -->
    <div class="modal fade" id="modalNuevaCamara" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="crear">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Registrar Cámara CCTV</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label small fw-bold">Código Cámara *</label><input type="text" name="codigo_camara" class="form-control" placeholder="Ej: CAM-01" required></div>
                        <div class="col-md-8"><label class="form-label small fw-bold">Área *</label><select name="area_id" class="form-select" required><option value="">Seleccione...</option><?php foreach ($areas as $a): ?><option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Ubicación Exacta *</label><input type="text" name="ubicacion_exacta" class="form-control" placeholder="Ej: Ingreso Principal / Almacén" required></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Marca / Modelo</label><input type="text" name="marca_modelo" class="form-control" placeholder="Ej: Hikvision DS-2CD2043"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Tipo</label><select name="tipo_camara" class="form-select"><option>IP Domo</option><option>IP Bullet</option><option>PTZ</option><option>Analógica</option></select></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Dirección IP</label><input type="text" name="direccion_ip" class="form-control" placeholder="192.168.10.20"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">NVR / DVR</label><input type="text" name="nvr_dvr" class="form-control" placeholder="NVR-01"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Estado</label><select name="estado" class="form-select"><option>Operativa</option><option>Mantenimiento</option><option>Offline</option><option>Dañada</option></select></div>
                        <div class="col-md-8"><label class="form-label small fw-bold">Observaciones</label><input type="text" name="observaciones" class="form-control"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Editar Cámara -->
    <div class="modal fade" id="modalEditarCamara" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="actualizar">
                <input type="hidden" name="camara_id" id="edit_cam_id">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">Gestionar <span id="edit_cam_codigo" class="text-info"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label small fw-bold">Área</label><select name="area_id" id="edit_cam_area" class="form-select"><?php foreach ($areas as $a): ?><option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12"><label class="form-label small fw-bold">Ubicación Exacta</label><input type="text" name="ubicacion_exacta" id="edit_cam_ubic" class="form-control" required></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Dirección IP</label><input type="text" name="direccion_ip" id="edit_cam_ip" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">NVR / DVR</label><input type="text" name="nvr_dvr" id="edit_cam_nvr" class="form-control"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Estado</label><select name="estado" id="edit_cam_estado" class="form-select"><option>Operativa</option><option>Mantenimiento</option><option>Offline</option><option>Dañada</option></select></div>
                        <div class="col-12"><label class="form-label small fw-bold">Observaciones</label><textarea name="observaciones" id="edit_cam_obs" class="form-control" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-bold">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.btn-edit-cam').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('edit_cam_id').value = this.dataset.id;
                document.getElementById('edit_cam_codigo').textContent = this.dataset.codigo;
                document.getElementById('edit_cam_area').value = this.dataset.area;
                document.getElementById('edit_cam_ubic').value = this.dataset.ubic;
                document.getElementById('edit_cam_ip').value = this.dataset.ip;
                document.getElementById('edit_cam_nvr').value = this.dataset.nvr;
                document.getElementById('edit_cam_estado').value = this.dataset.estado;
                document.getElementById('edit_cam_obs').value = this.dataset.obs;
            });
        });
    </script>
</body>
</html>