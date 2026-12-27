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
        $codigo = trim($_POST['codigo_patrimonial'] ?? 'S/C');
        $areaId = (int)($_POST['area_id'] ?? 0);
        $tipo   = trim($_POST['tipo_equipo'] ?? 'LAPTOP');
        $marca  = trim($_POST['marca'] ?? '');
        $modelo = trim($_POST['modelo'] ?? '');
        $serie  = trim($_POST['numero_serie'] ?? '');
        $proc   = trim($_POST['procesador'] ?? '');
        $ram    = trim($_POST['memoria_ram'] ?? '');
        $disco  = trim($_POST['disco_duro'] ?? '');
        $estado = trim($_POST['estado'] ?? 'Disponible');
        $obs    = trim($_POST['observaciones'] ?? '');

        if ($areaId <= 0 || $marca === '' || $modelo === '') {
            $mensaje = 'Complete el área asignada, marca y modelo del equipo.';
            $tipoAlerta = 'danger';
        } else {
            try {
                $sql = "INSERT INTO dbo.Equipos
                        (CodigoPatrimonial, AreaID, TipoEquipo, Marca, Modelo, NumeroSerie, Procesador, MemoriaRAM, DiscoDuro, Estado, Observaciones)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $conn->prepare($sql)->execute([
                    $codigo !== '' ? $codigo : 'S/C',
                    $areaId, $tipo, $marca, $modelo,
                    $serie !== '' ? $serie : null,
                    $proc !== '' ? $proc : null,
                    $ram !== '' ? $ram : null,
                    $disco !== '' ? $disco : null,
                    $estado,
                    $obs !== '' ? $obs : null
                ]);
                $mensaje = "Equipo <strong>" . htmlspecialchars($marca . ' ' . $modelo) . "</strong> registrado correctamente.";
            } catch (Throwable $e) {
                $mensaje = 'Error al registrar equipo: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'actualizar') {
        $id     = (int)($_POST['equipo_id'] ?? 0);
        $areaId = (int)($_POST['area_id'] ?? 0);
        $tipo   = trim($_POST['tipo_equipo'] ?? 'LAPTOP');
        $estado = trim($_POST['estado'] ?? 'Disponible');
        $proc   = trim($_POST['procesador'] ?? '');
        $ram    = trim($_POST['memoria_ram'] ?? '');
        $disco  = trim($_POST['disco_duro'] ?? '');
        $obs    = trim($_POST['observaciones'] ?? '');

        if ($id > 0 && $areaId > 0) {
            try {
                $sql = "UPDATE dbo.Equipos
                        SET AreaID = ?, TipoEquipo = ?, Estado = ?, Procesador = ?, MemoriaRAM = ?, DiscoDuro = ?, Observaciones = ?, FechaActualizacion = GETDATE()
                        WHERE EquipoID = ?";
                $conn->prepare($sql)->execute([
                    $areaId, $tipo, $estado,
                    $proc !== '' ? $proc : null,
                    $ram !== '' ? $ram : null,
                    $disco !== '' ? $disco : null,
                    $obs !== '' ? $obs : null,
                    $id
                ]);
                $mensaje = 'Datos del equipo actualizados correctamente.';
            } catch (Throwable $e) {
                $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'eliminar') {
        $id = (int)($_POST['equipo_id'] ?? 0);
        if ($id > 0) {
            try {
                $conn->prepare("DELETE FROM dbo.Equipos WHERE EquipoID = ?")->execute([$id]);
                $mensaje = 'Equipo eliminado del inventario.';
            } catch (Throwable $e) {
                $mensaje = 'No se pudo eliminar (puede tener actas o asignaciones asociadas): ' . htmlspecialchars($e->getMessage());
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

$kpiTotal = 0; $kpiDisp = 0; $kpiAsig = 0; $kpiMant = 0;
try {
    $k = $conn->query("
        SELECT COUNT(*) AS Total,
               SUM(CASE WHEN Estado = 'Disponible' THEN 1 ELSE 0 END) AS Disp,
               SUM(CASE WHEN Estado = 'Asignado' THEN 1 ELSE 0 END) AS Asig,
               SUM(CASE WHEN Estado IN ('Mantenimiento', 'Baja') THEN 1 ELSE 0 END) AS Mant
        FROM dbo.Equipos
    ")->fetch();
    if ($k) {
        $kpiTotal = (int)$k['Total'];
        $kpiDisp  = (int)$k['Disp'];
        $kpiAsig  = (int)$k['Asig'];
        $kpiMant  = (int)$k['Mant'];
    }
} catch (Throwable $e) {}

$equipos = [];
try {
    $where = []; $params = [];
    if ($filtroEstado !== '' && in_array($filtroEstado, ['Disponible', 'Asignado', 'Mantenimiento', 'Baja'], true)) {
        $where[] = "E.Estado = ?";
        $params[] = $filtroEstado;
    }
    if ($busqueda !== '') {
        $where[] = "(E.CodigoPatrimonial LIKE ? OR E.Marca LIKE ? OR E.Modelo LIKE ? OR E.NumeroSerie LIKE ? OR E.TipoEquipo LIKE ? OR A.NombreArea LIKE ?)";
        $like = '%' . $busqueda . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    $sql = "SELECT E.*, A.NombreArea
            FROM dbo.Equipos E
            LEFT JOIN dbo.Areas A ON E.AreaID = A.AreaID";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY E.EquipoID DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $equipos = $stmt->fetchAll();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipos - Inventario TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-laptop text-primary me-1"></i> Gestión de Equipos de Cómputo</h4>
                    <small class="text-muted">Registro técnico y control de hardware por área asignada</small>
                </div>
                <div class="d-flex gap-2">
                    <a href="actas.php" class="btn btn-outline-dark fw-semibold">
                        <i class="bi bi-file-earmark-text me-1"></i> Ir a Actas
                    </a>
                    <button class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevoEquipo">
                        <i class="bi bi-plus-circle me-1"></i> Nuevo Equipo
                    </button>
                </div>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipoAlerta ?> alert-dismissible fade show py-2 small shadow-sm">
                    <?= $mensaje ?><button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- KPIs -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-dark border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Total Equipos</div>
                            <h4 class="fw-bold mb-0"><?= $kpiTotal ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-success border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Disponibles</div>
                            <h4 class="fw-bold text-success mb-0"><?= $kpiDisp ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-warning border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Asignados</div>
                            <h4 class="fw-bold text-warning mb-0"><?= $kpiAsig ?></h4>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card border-0 shadow-sm border-start border-danger border-4">
                        <div class="card-body py-3">
                            <div class="text-muted small">Mantenimiento / Baja</div>
                            <h4 class="fw-bold text-danger mb-0"><?= $kpiMant ?></h4>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtros -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input type="text" name="q" class="form-control form-control-sm" placeholder="Buscar por código, tipo, marca, modelo, serie o área..." value="<?= htmlspecialchars($busqueda) ?>">
                        </div>
                        <div class="col-md-3">
                            <select name="estado" class="form-select form-select-sm">
                                <option value="">Todos los estados</option>
                                <option value="Disponible" <?= $filtroEstado === 'Disponible' ? 'selected' : '' ?>>Disponible</option>
                                <option value="Asignado" <?= $filtroEstado === 'Asignado' ? 'selected' : '' ?>>Asignado</option>
                                <option value="Mantenimiento" <?= $filtroEstado === 'Mantenimiento' ? 'selected' : '' ?>>Mantenimiento</option>
                                <option value="Baja" <?= $filtroEstado === 'Baja' ? 'selected' : '' ?>>Baja</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                            <a href="equipos.php" class="btn btn-sm btn-outline-secondary">Limpiar</a>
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
                                    <th class="text-center" style="width: 55px;">N.°</th>
                                    <th>Área Asignada</th>
                                    <th>Tipo</th>
                                    <th>Marca / Modelo</th>
                                    <th>Serie</th>
                                    <th>Hardware</th>
                                    <th>Cód. Patrimonial</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($equipos)): ?>
                                    <tr><td colspan="9" class="text-center text-muted py-4">No hay equipos registrados con los filtros actuales.</td></tr>
                                <?php else: $n = 1; foreach ($equipos as $eq):
                                    $badge = 'bg-success';
                                    if ($eq['Estado'] === 'Asignado')      $badge = 'bg-warning text-dark';
                                    if ($eq['Estado'] === 'Mantenimiento') $badge = 'bg-info text-dark';
                                    if ($eq['Estado'] === 'Baja')          $badge = 'bg-danger';
                                ?>
                                    <tr>
                                        <td class="text-center fw-bold"><?= $n++ ?></td>
                                        <td><?= htmlspecialchars($eq['NombreArea'] ?? 'Sin área') ?></td>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($eq['TipoEquipo']) ?></span></td>
                                        <td><strong><?= htmlspecialchars($eq['Marca']) ?></strong> <?= htmlspecialchars($eq['Modelo']) ?></td>
                                        <td><?= htmlspecialchars($eq['NumeroSerie'] ?: '-') ?></td>
                                        <td class="text-muted">
                                            <?= htmlspecialchars(trim(($eq['Procesador'] ?? '') . ($eq['MemoriaRAM'] ? ' / ' . $eq['MemoriaRAM'] : '') . ($eq['DiscoDuro'] ? ' / ' . $eq['DiscoDuro'] : '')) ?: '-') ?>
                                        </td>
                                        <td class="fw-bold text-primary"><?= htmlspecialchars($eq['CodigoPatrimonial'] ?: 'S/C') ?></td>
                                        <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($eq['Estado']) ?></span></td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-eq"
                                                data-bs-toggle="modal" data-bs-target="#modalEditarEquipo"
                                                data-id="<?= $eq['EquipoID'] ?>"
                                                data-equipo="<?= htmlspecialchars($eq['Marca'] . ' ' . $eq['Modelo'], ENT_QUOTES) ?>"
                                                data-area="<?= $eq['AreaID'] ?>"
                                                data-tipo="<?= htmlspecialchars($eq['TipoEquipo'], ENT_QUOTES) ?>"
                                                data-estado="<?= htmlspecialchars($eq['Estado'], ENT_QUOTES) ?>"
                                                data-proc="<?= htmlspecialchars($eq['Procesador'] ?? '', ENT_QUOTES) ?>"
                                                data-ram="<?= htmlspecialchars($eq['MemoriaRAM'] ?? '', ENT_QUOTES) ?>"
                                                data-disco="<?= htmlspecialchars($eq['DiscoDuro'] ?? '', ENT_QUOTES) ?>"
                                                data-obs="<?= htmlspecialchars($eq['Observaciones'] ?? '', ENT_QUOTES) ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este equipo del inventario?');">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <input type="hidden" name="equipo_id" value="<?= $eq['EquipoID'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                            </form>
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

    <!-- Modal Nuevo Equipo -->
    <div class="modal fade" id="modalNuevoEquipo" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="crear">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Nuevo Equipo de Cómputo</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Código Patrimonial</label>
                            <input type="text" name="codigo_patrimonial" class="form-control" value="S/C" placeholder="Ej: S/C o PAT-001">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Área Asignada *</label>
                            <select name="area_id" class="form-select" required>
                                <option value="">-- Seleccionar Área --</option>
                                <?php foreach ($areas as $a): ?>
                                    <option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Tipo *</label>
                            <select name="tipo_equipo" class="form-select" required>
                                <option value="LAPTOP">LAPTOP</option>
                                <option value="AIO">AIO</option>
                                <option value="DESKTOP">DESKTOP</option>
                                <option value="MONITOR">MONITOR</option>
                                <option value="OTRO">OTRO</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Marca *</label>
                            <input type="text" name="marca" class="form-control" placeholder="Ej: Lenovo" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Modelo *</label>
                            <input type="text" name="modelo" class="form-control" placeholder="Ej: IdeaPad Slim 3" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">N.° de Serie</label>
                            <input type="text" name="numero_serie" class="form-control" placeholder="Ej: PF4YNFZA">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Procesador</label>
                            <input type="text" name="procesador" class="form-control" placeholder="Ej: 13th Gen Intel Core i5">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Memoria RAM</label>
                            <input type="text" name="memoria_ram" class="form-control" placeholder="Ej: 16 GB">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Disco Duro</label>
                            <input type="text" name="disco_duro" class="form-control" placeholder="Ej: 512 GB SSD">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Estado</label>
                            <select name="estado" class="form-select">
                                <option value="Disponible" selected>Disponible</option>
                                <option value="Asignado">Asignado</option>
                                <option value="Mantenimiento">Mantenimiento</option>
                                <option value="Baja">Baja</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Observaciones</label>
                            <input type="text" name="observaciones" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i> Guardar Equipo</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Editar Equipo -->
    <div class="modal fade" id="modalEditarEquipo" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="actualizar">
                <input type="hidden" name="equipo_id" id="edit_eq_id">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">Editar <span id="edit_eq_nombre" class="text-info"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Área Asignada</label>
                            <select name="area_id" id="edit_eq_area" class="form-select">
                                <?php foreach ($areas as $a): ?>
                                    <option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Tipo</label>
                            <select name="tipo_equipo" id="edit_eq_tipo" class="form-select">
                                <option value="LAPTOP">LAPTOP</option>
                                <option value="AIO">AIO</option>
                                <option value="DESKTOP">DESKTOP</option>
                                <option value="MONITOR">MONITOR</option>
                                <option value="OTRO">OTRO</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Estado</label>
                            <select name="estado" id="edit_eq_estado" class="form-select">
                                <option value="Disponible">Disponible</option>
                                <option value="Asignado">Asignado</option>
                                <option value="Mantenimiento">Mantenimiento</option>
                                <option value="Baja">Baja</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Procesador</label>
                            <input type="text" name="procesador" id="edit_eq_proc" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">RAM</label>
                            <input type="text" name="memoria_ram" id="edit_eq_ram" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Disco Duro</label>
                            <input type="text" name="disco_duro" id="edit_eq_disco" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Observaciones</label>
                            <textarea name="observaciones" id="edit_eq_obs" class="form-control" rows="2"></textarea>
                        </div>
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
        document.querySelectorAll('.btn-edit-eq').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('edit_eq_id').value = this.dataset.id;
                document.getElementById('edit_eq_nombre').textContent = this.dataset.equipo;
                document.getElementById('edit_eq_area').value = this.dataset.area;
                document.getElementById('edit_eq_tipo').value = this.dataset.tipo;
                document.getElementById('edit_eq_estado').value = this.dataset.estado;
                document.getElementById('edit_eq_proc').value = this.dataset.proc;
                document.getElementById('edit_eq_ram').value = this.dataset.ram;
                document.getElementById('edit_eq_disco').value = this.dataset.disco;
                document.getElementById('edit_eq_obs').value = this.dataset.obs;
            });
        });
    </script>
</body>
</html>