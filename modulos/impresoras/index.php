<?php
require_once __DIR__ . '/../../config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: /sistema_tic/login.php");
    exit();
}

$mensaje = '';
$tipoAlerta = 'success';

// Procesar acciones POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $codigo = trim($_POST['codigo_patrimonial'] ?? '');
        $areaId = (int)($_POST['area_id'] ?? 0);
        $marca  = trim($_POST['marca'] ?? '');
        $modelo = trim($_POST['modelo'] ?? '');
        $serie  = trim($_POST['numero_serie'] ?? '');
        $ip     = trim($_POST['direccion_ip'] ?? '');
        $tipo   = trim($_POST['tipo_tecnologia'] ?? 'Láser');
        $estado = trim($_POST['estado'] ?? 'Operativa');
        $obs    = trim($_POST['observaciones'] ?? '');

        if ($areaId <= 0 || $marca === '' || $modelo === '') {
            $mensaje = 'Complete el área, la marca y el modelo de la impresora.';
            $tipoAlerta = 'danger';
        } else {
            try {
                $sql = "INSERT INTO dbo.Impresoras
                        (CodigoPatrimonial, AreaID, Marca, Modelo, NumeroSerie, DireccionIP, TipoTecnologia, Estado, Observaciones)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    $codigo !== '' ? $codigo : null,
                    $areaId,
                    $marca,
                    $modelo,
                    $serie !== '' ? $serie : null,
                    $ip !== '' ? $ip : null,
                    $tipo,
                    $estado,
                    $obs !== '' ? $obs : null
                ]);
                $mensaje = "Impresora <strong>" . htmlspecialchars($marca . ' ' . $modelo) . "</strong> registrada correctamente.";
                $tipoAlerta = 'success';
            } catch (Throwable $e) {
                $mensaje = 'Error al registrar la impresora: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'actualizar') {
        $id     = (int)($_POST['impresora_id'] ?? 0);
        $areaId = (int)($_POST['area_id'] ?? 0);
        $ip     = trim($_POST['direccion_ip'] ?? '');
        $estado = trim($_POST['estado'] ?? 'Operativa');
        $obs    = trim($_POST['observaciones'] ?? '');

        if ($id > 0 && $areaId > 0) {
            try {
                $sql = "UPDATE dbo.Impresoras
                        SET AreaID = ?, DireccionIP = ?, Estado = ?, Observaciones = ?, FechaActualizacion = GETDATE()
                        WHERE ImpresoraID = ?";
                $stmt = $conn->prepare($sql);
                $stmt->execute([$areaId, $ip !== '' ? $ip : null, $estado, $obs !== '' ? $obs : null, $id]);
                $mensaje = 'Estado y datos de la impresora actualizados correctamente.';
                $tipoAlerta = 'success';
            } catch (Throwable $e) {
                $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    }
}

// Cargar Áreas
$areas = [];
try {
    $areas = $conn->query("SELECT AreaID, NombreArea FROM dbo.Areas ORDER BY NombreArea ASC")->fetchAll();
} catch (Throwable $e) {}

// Filtros GET
$filtroEstado = trim($_GET['estado'] ?? '');
$busqueda     = trim($_GET['q'] ?? '');

// KPIs
$kpiTotal = 0; $kpiOperativas = 0; $kpiMant = 0; $kpiInop = 0;
try {
    $stmtKpi = $conn->query("
        SELECT
            COUNT(*) AS Total,
            SUM(CASE WHEN Estado = 'Operativa' THEN 1 ELSE 0 END) AS Operativas,
            SUM(CASE WHEN Estado = 'Mantenimiento' THEN 1 ELSE 0 END) AS Mant,
            SUM(CASE WHEN Estado IN ('Inoperativa', 'Baja') THEN 1 ELSE 0 END) AS Inop
        FROM dbo.Impresoras
    ");
    $k = $stmtKpi->fetch();
    if ($k) {
        $kpiTotal      = (int)$k['Total'];
        $kpiOperativas = (int)$k['Operativas'];
        $kpiMant       = (int)$k['Mant'];
        $kpiInop       = (int)$k['Inop'];
    }
} catch (Throwable $e) {}

// Listado
$impresoras = [];
try {
    $where = [];
    $params = [];

    if ($filtroEstado !== '' && in_array($filtroEstado, ['Operativa', 'Mantenimiento', 'Inoperativa', 'Baja'], true)) {
        $where[] = "I.Estado = ?";
        $params[] = $filtroEstado;
    }
    if ($busqueda !== '') {
        $where[] = "(I.CodigoPatrimonial LIKE ? OR I.Marca LIKE ? OR I.Modelo LIKE ? OR I.NumeroSerie LIKE ? OR I.DireccionIP LIKE ? OR A.NombreArea LIKE ?)";
        $like = '%' . $busqueda . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }

    $sqlList = "SELECT I.*, A.NombreArea
                FROM dbo.Impresoras I
                LEFT JOIN dbo.Areas A ON I.AreaID = A.AreaID";
    if (!empty($where)) {
        $sqlList .= " WHERE " . implode(' AND ', $where);
    }
    $sqlList .= " ORDER BY I.ImpresoraID DESC";

    $stmtList = $conn->prepare($sqlList);
    $stmtList->execute($params);
    $impresoras = $stmtList->fetchAll();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Impresoras - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">

            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-printer text-primary me-1"></i> Gestión de Impresoras</h4>
                    <small class="text-muted">Control de equipos de impresión, IPs y estado operativo por área</small>
                </div>
                <button class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevaImpresora">
                    <i class="bi bi-plus-circle me-1"></i> Nueva Impresora
                </button>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipoAlerta ?> alert-dismissible fade show py-2 small shadow-sm" role="alert">
                    <?= $mensaje ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- KPIs -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-dark border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Total Impresoras</div>
                            <h4 class="fw-bold mb-0"><?= $kpiTotal ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-success border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Operativas</div>
                            <h4 class="fw-bold text-success mb-0"><?= $kpiOperativas ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-warning border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Mantenimiento</div>
                            <h4 class="fw-bold text-warning mb-0"><?= $kpiMant ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-danger border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Inoperativas / Baja</div>
                            <h4 class="fw-bold text-danger mb-0"><?= $kpiInop ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtros -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" name="q" class="form-control" placeholder="Buscar por código, marca, modelo, serie, IP o área..." value="<?= htmlspecialchars($busqueda) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select name="estado" class="form-select form-select-sm">
                                <option value="">Todos los estados</option>
                                <option value="Operativa" <?= $filtroEstado === 'Operativa' ? 'selected' : '' ?>>Operativa</option>
                                <option value="Mantenimiento" <?= $filtroEstado === 'Mantenimiento' ? 'selected' : '' ?>>Mantenimiento</option>
                                <option value="Inoperativa" <?= $filtroEstado === 'Inoperativa' ? 'selected' : '' ?>>Inoperativa</option>
                                <option value="Baja" <?= $filtroEstado === 'Baja' ? 'selected' : '' ?>>Baja</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                            <a href="index.php" class="btn btn-sm btn-outline-secondary">Limpiar</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Tabla -->
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-dark">
                                <tr>
                                    <th>Cód. Patrimonial</th>
                                    <th>Área</th>
                                    <th>Marca / Modelo</th>
                                    <th>Serie</th>
                                    <th>IP / Red</th>
                                    <th>Tipo</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($impresoras)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">
                                            <i class="bi bi-printer fs-3 d-block mb-1 opacity-50"></i>
                                            No hay impresoras registradas con los filtros actuales.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($impresoras as $imp):
                                        $badge = 'bg-success';
                                        if ($imp['Estado'] === 'Mantenimiento') $badge = 'bg-warning text-dark';
                                        if ($imp['Estado'] === 'Inoperativa')   $badge = 'bg-danger';
                                        if ($imp['Estado'] === 'Baja')          $badge = 'bg-secondary';
                                    ?>
                                        <tr>
                                            <td class="fw-bold text-primary"><?= htmlspecialchars($imp['CodigoPatrimonial'] ?: 'S/C') ?></td>
                                            <td><?= htmlspecialchars($imp['NombreArea'] ?? 'Sin área') ?></td>
                                            <td><strong><?= htmlspecialchars($imp['Marca']) ?></strong> <?= htmlspecialchars($imp['Modelo']) ?></td>
                                            <td><?= htmlspecialchars($imp['NumeroSerie'] ?: '-') ?></td>
                                            <td><code><?= htmlspecialchars($imp['DireccionIP'] ?: 'USB / Local') ?></code></td>
                                            <td><?= htmlspecialchars($imp['TipoTecnologia']) ?></td>
                                            <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($imp['Estado']) ?></span></td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-sm btn-outline-primary btn-editar-imp"
                                                    data-bs-toggle="modal" data-bs-target="#modalEditarImpresora"
                                                    data-id="<?= $imp['ImpresoraID'] ?>"
                                                    data-area="<?= $imp['AreaID'] ?>"
                                                    data-equipo="<?= htmlspecialchars($imp['Marca'] . ' ' . $imp['Modelo'], ENT_QUOTES) ?>"
                                                    data-ip="<?= htmlspecialchars($imp['DireccionIP'] ?? '', ENT_QUOTES) ?>"
                                                    data-estado="<?= htmlspecialchars($imp['Estado'], ENT_QUOTES) ?>"
                                                    data-obs="<?= htmlspecialchars($imp['Observaciones'] ?? '', ENT_QUOTES) ?>">
                                                    <i class="bi bi-pencil-square me-1"></i> Gestionar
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

    <!-- Modal: Nueva Impresora -->
    <div class="modal fade" id="modalNuevaImpresora" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="crear">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Registrar Nueva Impresora</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Código Patrimonial</label>
                            <input type="text" name="codigo_patrimonial" class="form-control" placeholder="Ej: IMP-2026-001">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Área Asignada *</label>
                            <select name="area_id" class="form-select" required>
                                <option value="">Seleccione un área...</option>
                                <?php foreach ($areas as $a): ?>
                                    <option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Marca *</label>
                            <input type="text" name="marca" class="form-control" placeholder="Ej: HP, Epson, Ricoh" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Modelo *</label>
                            <input type="text" name="modelo" class="form-control" placeholder="Ej: LaserJet Pro M404" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">N° de Serie</label>
                            <input type="text" name="numero_serie" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Dirección IP</label>
                            <input type="text" name="direccion_ip" class="form-control" placeholder="Ej: 192.168.1.50">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Tipo / Tecnología</label>
                            <select name="tipo_tecnologia" class="form-select">
                                <option value="Láser">Láser</option>
                                <option value="Multifuncional">Multifuncional</option>
                                <option value="Tinta">Tinta / Ecotank</option>
                                <option value="Térmica">Térmica (Tickets)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Estado Inicial</label>
                            <select name="estado" class="form-select">
                                <option value="Operativa" selected>Operativa</option>
                                <option value="Mantenimiento">Mantenimiento</option>
                                <option value="Inoperativa">Inoperativa</option>
                                <option value="Baja">Baja</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Observaciones</label>
                            <textarea name="observaciones" class="form-control" rows="2" placeholder="Tóner, detalles de conexión, ubicación exacta..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i> Guardar Impresora</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Editar / Actualizar Estado -->
    <div class="modal fade" id="modalEditarImpresora" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="actualizar">
                <input type="hidden" name="impresora_id" id="edit_imp_id">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-tools me-1"></i> Gestionar <span id="edit_imp_nombre" class="text-info"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold">Área Asignada</label>
                            <select name="area_id" id="edit_imp_area" class="form-select" required>
                                <?php foreach ($areas as $a): ?>
                                    <option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Dirección IP</label>
                            <input type="text" name="direccion_ip" id="edit_imp_ip" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Estado</label>
                            <select name="estado" id="edit_imp_estado" class="form-select">
                                <option value="Operativa">Operativa</option>
                                <option value="Mantenimiento">Mantenimiento</option>
                                <option value="Inoperativa">Inoperativa</option>
                                <option value="Baja">Baja</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Observaciones / Historial rápido</label>
                            <textarea name="observaciones" id="edit_imp_obs" class="form-control" rows="3"></textarea>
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
        document.querySelectorAll('.btn-editar-imp').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('edit_imp_id').value = this.dataset.id;
                document.getElementById('edit_imp_nombre').textContent = this.dataset.equipo;
                document.getElementById('edit_imp_area').value = this.dataset.area;
                document.getElementById('edit_imp_ip').value = this.dataset.ip;
                document.getElementById('edit_imp_estado').value = this.dataset.estado;
                document.getElementById('edit_imp_obs').value = this.dataset.obs;
            });
        });
    </script>
</body>
</html>