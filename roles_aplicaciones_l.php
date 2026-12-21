<?php
include 'conexion.php';
ransaRequireAdministrator($dbmy);
ransaRequirePostCsrf('csrf');
ransaTogglePivot($dbmy, 'rol_aplicaciones', 'cod_rol', 'cod_aplicacion', 'cod_rol', 'cod_aplicacion', 'roles_aplicaciones.php', 'rol', 'Asociación actualizada correctamente', true);
