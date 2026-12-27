<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base = '/sistema_tic';
$rutaActual = $_SERVER['REQUEST_URI'] ?? '';

$esDashboard  = ($rutaActual === $base . '/' || strpos($rutaActual, '/sistema_tic/index.php') !== false);
$esHelpdesk   = strpos($rutaActual, '/modulos/helpdesk/') !== false;
$esInventario = strpos($rutaActual, '/modulos/inventario/') !== false;
$esEquipos    = $esInventario && (strpos($rutaActual, 'equipos.php') !== false || strpos($rutaActual, 'index.php') !== false || preg_match('#/modulos/inventario/?(\?.*)?$#', $rutaActual));
$esActas      = $esInventario && (strpos($rutaActual, 'actas.php') !== false || strpos($rutaActual, 'asignar.php') !== false || strpos($rutaActual, 'devolver.php') !== false || strpos($rutaActual, 'ver_acta.php') !== false);
$esImpresoras = strpos($rutaActual, '/modulos/impresoras/') !== false;
$esCCTV       = strpos($rutaActual, '/modulos/cctv/') !== false;
$esDigitaliz  = strpos($rutaActual, '/modulos/digitalizacion/') !== false;
$esUsuarios   = strpos($rutaActual, '/modulos/usuarios/') !== false;
?>
<style>
    body {
        background-color: #f4f6f9;
        font-family: 'Segoe UI', system-ui, sans-serif;
    }
    .tic-sidebar {
        width: 260px;
        min-height: 100vh;
        background: #0f172a;
        color: #cbd5e1;
        position: fixed;
        top: 0;
        left: 0;
        display: flex;
        flex-direction: column;
        z-index: 1000;
    }
    .tic-sidebar .brand-box {
        padding: 1.25rem 1.25rem 1rem;
        border-bottom: 1px solid rgba(255,255,255,0.08);
    }
    .tic-sidebar .user-box {
        padding: 0.9rem 1.25rem;
        border-bottom: 1px solid rgba(255,255,255,0.08);
        background: rgba(255,255,255,0.03);
    }
    .tic-sidebar .nav-link {
        color: #cbd5e1;
        padding: 0.65rem 1.25rem;
        font-size: 0.92rem;
        display: flex;
        align-items: center;
        gap: 0.65rem;
        border-radius: 6px;
        margin: 2px 10px;
        transition: all 0.2s;
    }
    .tic-sidebar .nav-link:hover {
        background: rgba(255,255,255,0.08);
        color: #fff;
    }
    .tic-sidebar .nav-link.active {
        background: #2563eb;
        color: #fff;
        font-weight: 600;
    }
    .tic-sidebar .sub-link {
        padding: 0.45rem 1rem 0.45rem 2.6rem;
        font-size: 0.86rem;
        color: #94a3b8;
        display: block;
        text-decoration: none;
        border-radius: 6px;
        margin: 1px 10px;
    }
    .tic-sidebar .sub-link:hover {
        color: #fff;
        background: rgba(255,255,255,0.06);
    }
    .tic-sidebar .sub-link.active {
        color: #60a5fa;
        font-weight: 600;
        background: rgba(37,99,235,0.15);
    }
    .main-content {
        margin-left: 260px;
        padding: 1.5rem;
        min-height: 100vh;
    }
</style>

<aside class="tic-sidebar">
    <div class="brand-box text-center">
        <div class="fw-bold text-white fs-5">
            <i class="bi bi-cpu-fill text-info me-1"></i> SISTEMA TIC
        </div>
        <small class="text-secondary">ECOSEM HUARAUCACA</small>
    </div>

    <div class="user-box d-flex align-items-center gap-2">
        <i class="bi bi-person-circle fs-3 text-info"></i>
        <div class="overflow-hidden">
            <div class="text-white fw-semibold small text-truncate">
                <?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrador') ?>
            </div>
            <span class="badge bg-primary-subtle text-primary" style="font-size: 0.7rem;">
                <?= htmlspecialchars($_SESSION['user_rol'] ?? 'Administrador') ?>
            </span>
        </div>
    </div>

    <nav class="flex-grow-1 py-3 overflow-y-auto">
        <a href="<?= $base ?>/index.php" class="nav-link <?= $esDashboard ? 'active' : '' ?>">
            <i class="bi bi-speedometer2"></i> MENÚ
        </a>

        <a href="<?= $base ?>/modulos/helpdesk/index.php" class="nav-link <?= $esHelpdesk ? 'active' : '' ?>">
            <i class="bi bi-headset"></i> HELPDESK
        </a>

        <a class="nav-link justify-content-between <?= $esInventario ? 'active' : '' ?>" 
           data-bs-toggle="collapse" href="#submenuInventario" role="button" 
           aria-expanded="<?= $esInventario ? 'true' : 'false' ?>" aria-controls="submenuInventario">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-pc-display"></i> INVENTARIO
            </span>
            <i class="bi bi-chevron-down small"></i>
        </a>
        <div class="collapse <?= $esInventario ? 'show' : '' ?>" id="submenuInventario">
            <a href="<?= $base ?>/modulos/inventario/equipos.php" class="sub-link <?= $esEquipos ? 'active' : '' ?>">
                <i class="bi bi-laptop me-1"></i> Equipos
            </a>
            <a href="<?= $base ?>/modulos/inventario/actas.php" class="sub-link <?= $esActas ? 'active' : '' ?>">
                <i class="bi bi-file-earmark-text me-1"></i> Actas
            </a>
        </div>

        <a href="<?= $base ?>/modulos/impresoras/index.php" class="nav-link <?= $esImpresoras ? 'active' : '' ?>">
            <i class="bi bi-printer"></i> IMPRESORAS
        </a>

        <a href="<?= $base ?>/modulos/cctv/index.php" class="nav-link <?= $esCCTV ? 'active' : '' ?>">
            <i class="bi bi-camera-video"></i> CCTV
        </a>

        <a href="<?= $base ?>/modulos/digitalizacion/index.php" class="nav-link <?= $esDigitaliz ? 'active' : '' ?>">
            <i class="bi bi-folder-check"></i> DIGITALIZACIÓN
        </a>

        <a href="<?= $base ?>/modulos/usuarios/index.php" class="nav-link <?= $esUsuarios ? 'active' : '' ?>">
            <i class="bi bi-shield-lock"></i> USUARIOS
        </a>
    </nav>

    <div class="p-3 border-top border-secondary border-opacity-25">
        <a href="<?= $base ?>/logout.php" class="btn btn-outline-danger w-100 btn-sm fw-semibold">
            <i class="bi bi-box-arrow-right me-1"></i> Cerrar Sesión
        </a>
    </div>
</aside>