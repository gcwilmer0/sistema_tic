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
        $usuario = trim($_POST['nombre_usuario'] ?? '');
        $nombre  = trim($_POST['nombre_completo'] ?? '');
        $pass    = trim((string)($_POST['password'] ?? ''));
        $rol     = trim($_POST['rol'] ?? 'Asistente de TIC');

        if ($usuario === '' || $pass === '') {
            $mensaje = 'Complete el nombre de usuario y la contraseña.';
            $tipoAlerta = 'danger';
        } else {
            try {
                // Se guarda en texto plano directamente sin password_hash
                $sql = "INSERT INTO dbo.Usuarios (NombreUsuario, PasswordHash, NombreCompleto, Rol, Estado)
                        VALUES (?, ?, ?, ?, 1)";
                $conn->prepare($sql)->execute([$usuario, $pass, $nombre !== '' ? $nombre : null, $rol]);
                $mensaje = "Usuario <strong>" . htmlspecialchars($usuario) . "</strong> creado correctamente.";
            } catch (Throwable $e) {
                $mensaje = 'Error al crear usuario (verifique que no exista): ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'actualizar') {
        $id     = (int)($_POST['usuario_id'] ?? 0);
        $nombre = trim($_POST['nombre_completo'] ?? '');
        $rol    = trim($_POST['rol'] ?? 'Asistente de TIC');
        $estado = (int)($_POST['estado'] ?? 1);
        $pass   = trim((string)($_POST['password'] ?? ''));

        if ($id > 0) {
            try {
                if ($pass !== '') {
                    // Se guarda en texto plano directamente sin password_hash
                    $conn->prepare("UPDATE dbo.Usuarios SET NombreCompleto = ?, Rol = ?, Estado = ?, PasswordHash = ? WHERE UsuarioID = ?")
                         ->execute([$nombre !== '' ? $nombre : null, $rol, $estado, $pass, $id]);
                } else {
                    $conn->prepare("UPDATE dbo.Usuarios SET NombreCompleto = ?, Rol = ?, Estado = ? WHERE UsuarioID = ?")
                         ->execute([$nombre !== '' ? $nombre : null, $rol, $estado, $id]);
                }
                $mensaje = 'Usuario actualizado correctamente.';
            } catch (Throwable $e) {
                $mensaje = 'Error al actualizar usuario: ' . htmlspecialchars($e->getMessage());
                $tipoAlerta = 'danger';
            }
        }
    } elseif ($accion === 'eliminar') {
        $id = (int)($_POST['usuario_id'] ?? 0);
        if ($id === (int)$_SESSION['user_id']) {
            $mensaje = 'No puedes eliminar tu propio usuario con sesión iniciada.';
            $tipoAlerta = 'warning';
        } elseif ($id > 0) {
            try {
                $conn->prepare("DELETE FROM dbo.Usuarios WHERE UsuarioID = ?")->execute([$id]);
                $mensaje = 'Usuario eliminado correctamente.';
            } catch (Throwable $e) {
                $conn->prepare("UPDATE dbo.Usuarios SET Estado = 0 WHERE UsuarioID = ?")->execute([$id]);
                $mensaje = 'El usuario tiene historial y fue desactivado en su lugar.';
                $tipoAlerta = 'warning';
            }
        }
    }
}

$usuarios = [];
try {
    $usuarios = $conn->query("SELECT * FROM dbo.Usuarios ORDER BY Estado DESC, UsuarioID ASC")->fetchAll();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuarios del Sistema - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">
        <div class="container-fluid px-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-shield-lock text-primary me-1"></i> Usuarios del Sistema</h4>
                    <small class="text-muted">Cuentas de acceso, roles y estado para el Sistema TIC</small>
                </div>
                <button class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevoUsuario">
                    <i class="bi bi-person-plus me-1"></i> Nuevo Usuario
                </button>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipoAlerta ?> alert-dismissible fade show py-2 small shadow-sm">
                    <?= $mensaje ?><button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 60px;">N.°</th>
                                    <th>Usuario (Login)</th>
                                    <th>Nombre Completo</th>
                                    <th>Rol</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-end" style="width: 150px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($usuarios)): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-4">No hay usuarios registrados.</td></tr>
                                <?php else: $n = 1; foreach ($usuarios as $u): ?>
                                    <tr>
                                        <td class="text-center fw-bold text-muted"><?= $n++ ?></td>
                                        <td class="fw-bold text-primary"><?= htmlspecialchars($u['NombreUsuario']) ?></td>
                                        <td><?= htmlspecialchars($u['NombreCompleto'] ?? '-') ?></td>
                                        <td><span class="badge bg-info text-dark"><?= htmlspecialchars($u['Rol']) ?></span></td>
                                        <td class="text-center">
                                            <span class="badge bg-<?= ((int)$u['Estado'] === 1) ? 'success' : 'secondary' ?>">
                                                <?= ((int)$u['Estado'] === 1) ? 'Activo' : 'Inactivo' ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-usr"
                                                data-bs-toggle="modal" data-bs-target="#modalEditarUsuario"
                                                data-id="<?= $u['UsuarioID'] ?>"
                                                data-login="<?= htmlspecialchars($u['NombreUsuario'], ENT_QUOTES) ?>"
                                                data-nombre="<?= htmlspecialchars($u['NombreCompleto'] ?? '', ENT_QUOTES) ?>"
                                                data-rol="<?= htmlspecialchars($u['Rol'], ENT_QUOTES) ?>"
                                                data-estado="<?= (int)$u['Estado'] ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este usuario?');">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <input type="hidden" name="usuario_id" value="<?= $u['UsuarioID'] ?>">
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

    <!-- Modal Nuevo Usuario -->
    <div class="modal fade" id="modalNuevoUsuario" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="crear">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-plus me-1"></i> Crear Usuario</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label small fw-bold">Usuario (Login) *</label><input type="text" name="nombre_usuario" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label small fw-bold">Nombre Completo</label><input type="text" name="nombre_completo" class="form-control"></div>
                    <div class="mb-3"><label class="form-label small fw-bold">Contraseña *</label><input type="password" name="password" class="form-control" required></div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">Rol</label>
                        <select name="rol" class="form-select" required>
                            <option value="Jefe de TIC">Jefe de TIC</option>
                            <option value="Asistente de TIC" selected>Asistente de TIC</option>
                            <option value="Auxiliar de TIC">Auxiliar de TIC</option>
                            <option value="Practicante">Practicante</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Crear Acceso</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Editar Usuario -->
    <div class="modal fade" id="modalEditarUsuario" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="accion" value="actualizar">
                <input type="hidden" name="usuario_id" id="edit_usr_id">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">Editar <span id="edit_usr_login" class="text-info"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label small fw-bold">Nombre Completo</label><input type="text" name="nombre_completo" id="edit_usr_nombre" class="form-control"></div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Rol</label>
                        <select name="rol" id="edit_usr_rol" class="form-select" required>
                            <option value="Jefe de TIC">Jefe de TIC</option>
                            <option value="Asistente de TIC">Asistente de TIC</option>
                            <option value="Auxiliar de TIC">Auxiliar de TIC</option>
                            <option value="Practicante">Practicante</option>
                        </select>
                    </div>
                    <div class="mb-3"><label class="form-label small fw-bold">Estado</label><select name="estado" id="edit_usr_estado" class="form-select"><option value="1">Activo</option><option value="0">Inactivo</option></select></div>
                    <div class="mb-0"><label class="form-label small fw-bold">Nueva Contraseña (opcional)</label><input type="password" name="password" class="form-control" placeholder="Dejar en blanco para no cambiar"></div>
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
        document.querySelectorAll('.btn-edit-usr').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('edit_usr_id').value = this.dataset.id;
                document.getElementById('edit_usr_login').textContent = this.dataset.login;
                document.getElementById('edit_usr_nombre').value = this.dataset.nombre;
                document.getElementById('edit_usr_rol').value = this.dataset.rol;
                document.getElementById('edit_usr_estado').value = this.dataset.estado;
            });
        });
    </script>
</body>
</html>