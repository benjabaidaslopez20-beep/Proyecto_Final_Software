<?php

require_once "../config/auth.php";
require_once "../config/conexion.php";


// =====================================================
// AGREGAR CLIENTE (formulario de la ventana emergente)
// =====================================================

$error = "";

$datos = [
    "nombre"    => "",
    "documento" => "",
    "telefono"  => "",
    "email"     => "",
    "cuit"      => "",
    "direccion" => ""
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    foreach ($datos as $campo => $valor) {
        $datos[$campo] = trim($_POST[$campo] ?? "");
    }

    // El DNI se guarda solo con números (sin puntos ni espacios)
    $datos["documento"] = preg_replace("/\D/", "", $datos["documento"]);

    // El teléfono se guarda solo con números (sin espacios, guiones ni paréntesis)
    $datos["telefono"] = preg_replace("/\D/", "", $datos["telefono"]);


    if ($datos["nombre"] === "") {

        $error = "El nombre y apellido es obligatorio.";

    } elseif ($datos["documento"] !== "" && !preg_match('/^\d{7,8}$/', $datos["documento"])) {

        // El DNI es opcional, pero si se carga debe tener 7 u 8 números
        $error = "El DNI debe tener entre 7 y 8 números.";

    } elseif ($datos["telefono"] !== "" && !preg_match('/^\d{10,13}$/', $datos["telefono"])) {

        // El teléfono es opcional, pero si se carga debe tener entre 10 y 13 números
        $error = "El número de contacto debe tener entre 10 y 13 números (con código de área).";

    } elseif ($datos["email"] !== "" && !filter_var($datos["email"], FILTER_VALIDATE_EMAIL)) {

        $error = "El email no tiene un formato válido.";

    } else {

        // Si cargaron DNI, verificamos que no exista ya
        $existe = false;

        if ($datos["documento"] !== "") {

            $verificar = $conexion->prepare(
                "SELECT id FROM clientes WHERE documento = ? LIMIT 1"
            );

            $verificar->bind_param("s", $datos["documento"]);
            $verificar->execute();

            $existe = $verificar->get_result()->num_rows > 0;

            $verificar->close();
        }

        if ($existe) {

            $error = "Ya existe un cliente con ese DNI.";

        } else {

            // Los campos vacíos se guardan como NULL
            $nombre    = $datos["nombre"];
            $documento = $datos["documento"] !== "" ? $datos["documento"] : null;
            $telefono  = $datos["telefono"]  !== "" ? $datos["telefono"]  : null;
            $email     = $datos["email"]     !== "" ? $datos["email"]     : null;
            $cuit      = $datos["cuit"]      !== "" ? $datos["cuit"]      : null;
            $direccion = $datos["direccion"] !== "" ? $datos["direccion"] : null;

            $insertar = $conexion->prepare(
                "INSERT INTO clientes (nombre, documento, telefono, email, cuit, direccion)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );

            $insertar->bind_param(
                "ssssss",
                $nombre, $documento, $telefono, $email, $cuit, $direccion
            );

            if ($insertar->execute()) {

                header("Location: index.php?ok=1");
                exit;

            } else {

                $error = "No se pudo guardar el cliente.";
            }
        }
    }
}


// =====================================================
// BUSCADOR (por DNI o por nombre y apellido)
// Cada palabra escrita debe aparecer en el nombre o en el DNI,
// así "Juan Pérez" y "Pérez Juan" encuentran al mismo cliente.
// =====================================================

$busqueda = trim($_GET["q"] ?? "");

$sql = "SELECT id, nombre, documento, telefono, email, direccion, cuit, fecha_creacion
        FROM clientes";

$tipos      = "";
$parametros = [];

if ($busqueda !== "") {

    $condiciones = [];

    foreach (preg_split("/\s+/", $busqueda) as $palabra) {

        $solo_numeros = preg_replace("/\D/", "", $palabra);

        $condiciones[] = "(nombre LIKE ? OR documento LIKE ?)";

        $parametros[] = "%" . $palabra . "%";
        $parametros[] = "%" . ($solo_numeros !== "" ? $solo_numeros : $palabra) . "%";

        $tipos .= "ss";
    }

    $sql .= " WHERE " . implode(" AND ", $condiciones);
}

$sql .= " ORDER BY nombre ASC";

$consulta = $conexion->prepare($sql);

if ($tipos !== "") {
    $consulta->bind_param($tipos, ...$parametros);
}

$consulta->execute();

$clientes = $consulta->get_result();

$total_clientes = $clientes->num_rows;


// Función chica para mostrar "-" cuando un dato está vacío
function mostrar($valor)
{
    return ($valor === null || $valor === "")
        ? "-"
        : htmlspecialchars($valor);
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Clientes - Sistema de Gestión</title>

    <link rel="stylesheet" href="../css/estilos.css">

    <link rel="stylesheet" href="../css/formularios.css?v=1">

    <link rel="stylesheet" href="../css/clientes.css?v=1">

    <style>
        .cli-aviso-dni {
            display: block;
            min-height: 16px;
            margin-top: 4px;
            font-size: 12px;
            color: #c62828;
        }
    </style>

</head>


<body>


    <!-- ==========================================
         BARRA LATERAL
    =========================================== -->

    <?php
        $menu_activo = "clientes";
        $prefijo = "../";
        require "../config/menu.php";
    ?>



    <!-- ==========================================
         CONTENIDO PRINCIPAL
    =========================================== -->

    <main class="main">


        <!-- ENCABEZADO -->

        <header class="header">

            <h2>
                Clientes
            </h2>

            <p>
                Buscá, consultá y agregá clientes.
            </p>

        </header>


        <?php if (isset($_GET["ok"])) { ?>

            <div class="cli-mensaje cli-mensaje-ok">
                Cliente agregado correctamente.
            </div>

        <?php } ?>



        <!-- ==========================================
             BARRA DE BÚSQUEDA + BOTÓN AGREGAR
        =========================================== -->

        <section class="cli-barra">

            <form method="GET" class="cli-buscador">

                <input
                    type="text"
                    name="q"
                    value="<?php echo htmlspecialchars($busqueda); ?>"
                    placeholder="Buscar por DNI o por nombre y apellido..."
                    autocomplete="off"
                >

                <button type="submit" class="cli-btn-buscar">
                    🔍 Buscar
                </button>

                <?php if ($busqueda !== "") { ?>

                    <a href="index.php" class="cli-btn-limpiar">
                        Limpiar
                    </a>

                <?php } ?>

            </form>

            <button type="button" class="cli-btn-nuevo" id="btnNuevoCliente">
                ➕ Nuevo cliente
            </button>

        </section>


        <p class="cli-contador">
            <?php echo $total_clientes; ?>
            <?php echo $total_clientes == 1 ? "cliente" : "clientes"; ?>
            <?php echo $busqueda !== "" ? "encontrado(s)" : ""; ?>
        </p>



        <!-- ==========================================
             TABLA DE CLIENTES
        =========================================== -->

        <section class="cli-tabla-caja">

            <table class="cli-tabla">

                <thead>

                    <tr>
                        <th>Nombre y apellido</th>
                        <th>DNI</th>
                        <th>Contacto</th>
                        <th>Email</th>
                        <th>Dirección</th>
                        <th>CUIT</th>
                        <th>Fecha de registro</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if ($total_clientes == 0) { ?>

                        <tr>
                            <td colspan="7" class="cli-vacio">
                                <?php echo $busqueda !== ""
                                    ? "No se encontraron clientes con esa búsqueda."
                                    : "Todavía no hay clientes cargados."; ?>
                            </td>
                        </tr>

                    <?php } ?>


                    <?php while ($c = $clientes->fetch_assoc()) { ?>

                        <tr>

                            <td class="cli-nombre">
                                <?php echo htmlspecialchars($c["nombre"]); ?>
                            </td>

                            <td><?php echo mostrar($c["documento"]); ?></td>

                            <td><?php echo mostrar($c["telefono"]); ?></td>

                            <td><?php echo mostrar($c["email"]); ?></td>

                            <td><?php echo mostrar($c["direccion"]); ?></td>

                            <td><?php echo mostrar($c["cuit"]); ?></td>

                            <td>
                                <?php echo date("d/m/Y H:i", strtotime($c["fecha_creacion"])); ?>
                            </td>

                        </tr>

                    <?php } ?>

                </tbody>

            </table>

        </section>


    </main>



    <!-- ==========================================
         VENTANA EMERGENTE: NUEVO CLIENTE
    =========================================== -->

    <dialog class="cli-modal" id="modalCliente">

        <form method="POST" class="cli-modal-form">

            <div class="cli-modal-titulo">

                <h3>Nuevo cliente</h3>

                <button type="button" class="cli-modal-cerrar" id="btnCerrarModal">
                    ✕
                </button>

            </div>


            <?php if ($error !== "") { ?>

                <div class="cli-mensaje cli-mensaje-error">
                    <?php echo htmlspecialchars($error); ?>
                </div>

            <?php } ?>


            <div class="campo">
                <label>Nombre y apellido *</label>
                <input
                    type="text"
                    name="nombre"
                    maxlength="150"
                    required
                    value="<?php echo htmlspecialchars($datos["nombre"]); ?>"
                >
            </div>


            <div class="cli-fila">

                <div class="campo">
                    <label>DNI</label>
                    <input
                        type="text"
                        name="documento"
                        id="campoDni"
                        pattern="\d{7,8}"
                        inputmode="numeric"
                        autocomplete="off"
                        title="El DNI debe tener 7 u 8 números"
                        value="<?php echo htmlspecialchars($datos["documento"]); ?>"
                    >
                    <small class="cli-aviso-dni" id="avisoDni"></small>
                </div>

                <div class="campo">
                    <label>CUIT</label>
                    <input
                        type="text"
                        name="cuit"
                        id="campoCuit"
                        maxlength="13"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="20-12345678-9"
                        value="<?php echo htmlspecialchars($datos["cuit"]); ?>"
                    >
                </div>

            </div>


            <div class="cli-fila">

                <div class="campo">
                    <label>Número de contacto</label>
                    <input
                        type="text"
                        name="telefono"
                        id="campoTelefono"
                        pattern="\d{10,13}"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="Ej: 3424123456"
                        title="Código de área + número, entre 10 y 13 números"
                        value="<?php echo htmlspecialchars($datos["telefono"]); ?>"
                    >
                    <small class="cli-aviso-dni" id="avisoTelefono"></small>
                </div>

                <div class="campo">
                    <label>Email</label>
                    <input
                        type="email"
                        name="email"
                        maxlength="150"
                        value="<?php echo htmlspecialchars($datos["email"]); ?>"
                    >
                </div>

            </div>


            <div class="campo">
                <label>Dirección</label>
                <input
                    type="text"
                    name="direccion"
                    maxlength="255"
                    value="<?php echo htmlspecialchars($datos["direccion"]); ?>"
                >
            </div>


            <div class="cli-modal-botones">

                <button type="button" class="cli-btn-cancelar" id="btnCancelarModal">
                    Cancelar
                </button>

                <button type="submit" class="btn-guardar">
                    Guardar cliente
                </button>

            </div>

        </form>

    </dialog>



    <script>

        var modal = document.getElementById("modalCliente");

        document.getElementById("btnNuevoCliente").addEventListener("click", function () {
            modal.showModal();
        });

        document.getElementById("btnCerrarModal").addEventListener("click", function () {
            modal.close();
        });

        document.getElementById("btnCancelarModal").addEventListener("click", function () {
            modal.close();
        });

        // ---- DNI: solo números, entre 7 y 8, con avisos ----
        var campoDni = document.getElementById("campoDni");
        var avisoDni = document.getElementById("avisoDni");

        function actualizarAvisoDni(advertencia) {

            if (advertencia) {
                avisoDni.textContent = advertencia;
                return;
            }

            var largo = campoDni.value.length;

            if (largo > 0 && largo < 7) {
                avisoDni.textContent = "El DNI debe tener 7 u 8 números (" + largo + " cargados).";
            } else {
                avisoDni.textContent = "";
            }
        }

        campoDni.addEventListener("input", function () {

            var original = campoDni.value;
            var limpio = original.replace(/\D/g, "");
            var advertencia = "";

            if (limpio !== original) {
                advertencia = "Solo se pueden ingresar números.";
            }

            if (limpio.length > 8) {
                limpio = limpio.substring(0, 8);
                advertencia = "El DNI no puede tener más de 8 números.";
            }

            campoDni.value = limpio;
            actualizarAvisoDni(advertencia);
        });

        actualizarAvisoDni("");

        // ---- CUIT: formato automático XX-XXXXXXXX-X ----
        var campoCuit = document.getElementById("campoCuit");

        function formatearCuit() {

            var n = campoCuit.value.replace(/\D/g, "").substring(0, 11);

            if (n.length > 10) {
                campoCuit.value = n.substring(0, 2) + "-" + n.substring(2, 10) + "-" + n.substring(10);
            } else if (n.length > 2) {
                campoCuit.value = n.substring(0, 2) + "-" + n.substring(2);
            } else {
                campoCuit.value = n;
            }
        }

        campoCuit.addEventListener("input", formatearCuit);

        formatearCuit();

        // ---- Teléfono: solo números, entre 10 y 13, con avisos ----
        var campoTelefono = document.getElementById("campoTelefono");
        var avisoTelefono = document.getElementById("avisoTelefono");

        function actualizarAvisoTelefono(advertencia) {

            if (advertencia) {
                avisoTelefono.textContent = advertencia;
                return;
            }

            var largo = campoTelefono.value.length;

            if (largo > 0 && largo < 10) {
                avisoTelefono.textContent = "Cargá el código de área + número, sin 0 ni 15 (" + largo + " de 10 números).";
            } else {
                avisoTelefono.textContent = "";
            }
        }

        campoTelefono.addEventListener("input", function () {

            var original = campoTelefono.value;
            var limpio = original.replace(/\D/g, "");
            var advertencia = "";

            if (limpio !== original) {
                advertencia = "Solo se pueden ingresar números.";
            }

            if (limpio.length > 13) {
                limpio = limpio.substring(0, 13);
                advertencia = "El número no puede tener más de 13 dígitos.";
            }

            campoTelefono.value = limpio;
            actualizarAvisoTelefono(advertencia);
        });

        actualizarAvisoTelefono("");

        // Cerrar al hacer click en el fondo oscuro
        modal.addEventListener("click", function (e) {
            if (e.target === modal) {
                modal.close();
            }
        });

        <?php if ($error !== "") { ?>
        // Si hubo un error al guardar, se vuelve a abrir con los datos cargados
        modal.showModal();
        <?php } ?>

    </script>


</body>

</html>
