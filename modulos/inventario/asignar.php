<?php
require_once __DIR__ . '/../../config/conexion.php';

if (empty($_SESSION['user_id'])) {
    header("Location: /sistema_tic/login.php");
    exit();
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $equipoID      = (int)($_POST['equipo_id'] ?? 0);
    $areaID        = (int)($_POST['area_id'] ?? 0);
    $receptor      = trim($_POST['receptor_nombre'] ?? '');
    $jefeArea      = trim($_POST['jefe_area'] ?? '');
    $ticEntrega    = trim($_POST['tic_entrega'] ?? '');
    $contraguardia = trim($_POST['contraguardia'] ?? '');
    $estadoEntrega = trim($_POST['estado_entrega'] ?? 'Operativo / Óptimas condiciones');
    $accesorios    = trim($_POST['accesorios'] ?? '');
    $observaciones = trim($_POST['observaciones'] ?? '');

    if ($equipoID <= 0) {
        $error = "Debe seleccionar un equipo disponible.";
    } else {
        try {
            $conn->beginTransaction();

            // Generar correlativo automático TIC-YYYY-0001
            $anioActual = date("Y");
            $stmtCorr = $conn->prepare("SELECT TOP 1 CodigoActa FROM dbo.ActasEntrega WHERE CodigoActa LIKE ? ORDER BY ActaEntregaID DESC");
            $stmtCorr->execute(["TIC-" . $anioActual . "-%"]);
            $ultimaActa = $stmtCorr->fetch(PDO::FETCH_ASSOC);

            if ($ultimaActa && !empty($ultimaActa['CodigoActa'])) {
                $partes = explode("-", $ultimaActa['CodigoActa']);
                $siguienteNumero = intval(end($partes)) + 1;
            } else {
                $siguienteNumero = 1;
            }
            $codigoActa = "TIC-" . $anioActual . "-" . str_pad($siguienteNumero, 4, "0", STR_PAD_LEFT);

            // 1. Registrar Asignación
            $stmtAsig = $conn->prepare("INSERT INTO dbo.Asignaciones (EquipoID, AreaID, ReceptorNombre, EstadoAsignacion, FechaAsignacion) VALUES (?, ?, ?, 'Activa', GETDATE())");
            $stmtAsig->execute([$equipoID, $areaID > 0 ? $areaID : null, $receptor]);

            $stmtId = $conn->query("SELECT SCOPE_IDENTITY() AS ID");
            $asignacionID = $stmtId->fetch(PDO::FETCH_ASSOC)['ID'];

            // 2. Registrar Acta de Entrega
            $stmtActa = $conn->prepare("INSERT INTO dbo.ActasEntrega (CodigoActa, AsignacionID, EstadoEquipoEntrega, AccesoriosIncluidos, ObservacionesEntrega, JefeAreaRecepcion, PersonalTicEntrega, ContraguardiaUsuario, FirmaUsuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $stmtActa->execute([$codigoActa, $asignacionID, $estadoEntrega, $accesorios, $observaciones, $jefeArea, $ticEntrega, $contraguardia]);

            // 3. Actualizar estado del equipo a 'Asignado'
            $stmtEq = $conn->prepare("UPDATE dbo.Equipos SET Estado = 'Asignado', AreaID = COALESCE(NULLIF(?, 0), AreaID) WHERE EquipoID = ?");
            $stmtEq->execute([$areaID, $equipoID]);

            $conn->commit();
            header("Location: actas.php?mensaje=asignado_exito");
            exit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            $error = "Error al procesar la asignación: " . $e->getMessage();
        }
    }
}

// Cargar equipos disponibles
$equiposDisponibles = [];
try {
    $equiposDisponibles = $conn->query("
        SELECT E.*, A.NombreArea
        FROM dbo.Equipos E
        LEFT JOIN dbo.Areas A ON E.AreaID = A.AreaID
        WHERE E.Estado = 'Disponible'
        ORDER BY E.EquipoID DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Cargar áreas
$areas = [];
try {
    $areas = $conn->query("SELECT AreaID, NombreArea FROM dbo.Areas ORDER BY NombreArea ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Asignación y Acta - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>

    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content" style="max-width: 1000px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="fw-bold mb-0"><i class="bi bi-box-arrow-right text-primary me-1"></i> Nueva Asignación y Acta de Entrega</h4>
            <a href="actas.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Volver a Actas</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form action="asignar.php" method="POST" class="card p-4 shadow-sm border-0">
            <!-- 1. Equipo -->
            <h6 class="text-primary fw-bold mb-3"><i class="bi bi-laptop me-1"></i> 1. Seleccionar Equipo Disponible</h6>
            <div class="mb-3">
                <select id="select_equipo" name="equipo_id" class="form-select" required>
                    <option value="">-- Seleccione un equipo disponible --</option>
                    <?php foreach ($equiposDisponibles as $eq): ?>
                        <option value="<?= $eq['EquipoID'] ?>"
                                data-tipo="<?= htmlspecialchars($eq['TipoEquipo'] ?? '') ?>"
                                data-marca="<?= htmlspecialchars($eq['Marca'] ?? '') ?>"
                                data-modelo="<?= htmlspecialchars($eq['Modelo'] ?? '') ?>"
                                data-serie="<?= htmlspecialchars($eq['NumeroSerie'] ?? '') ?>"
                                data-patrimonial="<?= htmlspecialchars($eq['CodigoPatrimonial'] ?? 'S/C') ?>"
                                data-procesador="<?= htmlspecialchars($eq['Procesador'] ?? '') ?>"
                                data-ram="<?= htmlspecialchars($eq['MemoriaRAM'] ?? '') ?>"
                                data-disco="<?= htmlspecialchars($eq['DiscoDuro'] ?? '') ?>">
                            [<?= htmlspecialchars($eq['CodigoPatrimonial'] ?: 'S/C') ?>] <?= htmlspecialchars($eq['Marca'] . ' ' . $eq['Modelo']) ?> (Serie: <?= htmlspecialchars($eq['NumeroSerie'] ?: '-') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($equiposDisponibles)): ?>
                    <div class="form-text text-danger">No hay equipos con estado "Disponible". Registra o libera un equipo en el submenú Equipos.</div>
                <?php endif; ?>
            </div>

            <div class="bg-light p-3 rounded mb-4 border small">
                <div class="row mb-2">
                    <div class="col-md-3"><span class="text-muted">Tipo:</span><br><strong id="lbl_tipo">-</strong></div>
                    <div class="col-md-3"><span class="text-muted">Marca / Modelo:</span><br><strong id="lbl_marcamodelo">-</strong></div>
                    <div class="col-md-3"><span class="text-muted">N.° Serie:</span><br><strong id="lbl_serie">-</strong></div>
                    <div class="col-md-3"><span class="text-muted">Cód. Patrimonial:</span><br><strong id="lbl_patrimonial">-</strong></div>
                </div>
                <div class="row border-top pt-2">
                    <div class="col-md-4"><span class="text-muted">Procesador:</span><br><strong id="lbl_procesador">-</strong></div>
                    <div class="col-md-4"><span class="text-muted">Memoria RAM:</span><br><strong id="lbl_ram">-</strong></div>
                    <div class="col-md-4"><span class="text-muted">Disco Duro:</span><br><strong id="lbl_disco">-</strong></div>
                </div>
            </div>

            <!-- 2. Área y Responsables -->
            <h6 class="text-primary fw-bold mb-3"><i class="bi bi-people me-1"></i> 2. Área y Responsables del Acta</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Área de Destino *</label>
                    <select name="area_id" class="form-select" required>
                        <option value="">-- Seleccione Área --</option>
                        <?php foreach ($areas as $a): ?>
                            <option value="<?= $a['AreaID'] ?>"><?= htmlspecialchars($a['NombreArea']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Colaborador / Receptor *</label>
                    <input type="text" name="receptor_nombre" class="form-control" placeholder="Nombre y cargo de quien recibe" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Jefe de Área / Relevo</label>
                    <input type="text" name="jefe_area" class="form-control" placeholder="Nombre del jefe de área">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Personal TIC que Entrega *</label>
                    <input type="text" name="tic_entrega" class="form-control" value="<?= htmlspecialchars($_SESSION['user_name'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Contraguardia (Opcional)</label>
                    <input type="text" name="contraguardia" class="form-control" placeholder="Nombre de contraguardia">
                </div>
            </div>

            <!-- 3. Detalles de Entrega -->
            <h6 class="text-primary fw-bold mb-3"><i class="bi bi-clipboard-check me-1"></i> 3. Conformidad y Observaciones</h6>
            <div class="mb-3">
                <label class="form-label small fw-bold">Estado Físico del Equipo *</label>
                <input type="text" name="estado_entrega" class="form-control" value="Operativo / Óptimas condiciones" required>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-bold">Accesorios Incluidos</label>
                <textarea name="accesorios" class="form-control" rows="2" placeholder="Ej: Cargador, Mouse, Maletín">Cargador, Mouse</textarea>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-bold">Observaciones</label>
                <textarea name="observaciones" class="form-control" rows="2"></textarea>
            </div>

            <button type="submit" class="btn btn-success fw-bold py-2">
                <i class="bi bi-check-circle me-1"></i> Registrar Entrega y Generar Acta
            </button>
        </form>
    </div>

    <script>
        document.getElementById('select_equipo').addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            document.getElementById('lbl_tipo').innerText = opt.dataset.tipo || '-';
            document.getElementById('lbl_marcamodelo').innerText = ((opt.dataset.marca || '') + ' ' + (opt.dataset.modelo || '')).trim() || '-';
            document.getElementById('lbl_serie').innerText = opt.dataset.serie || '-';
            document.getElementById('lbl_patrimonial').innerText = opt.dataset.patrimonial || '-';
            document.getElementById('lbl_procesador').innerText = opt.dataset.procesador || '-';
            document.getElementById('lbl_ram').innerText = opt.dataset.ram || '-';
            document.getElementById('lbl_disco').innerText = opt.dataset.disco || '-';
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>