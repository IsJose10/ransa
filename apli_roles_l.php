<?php
include 'conexion.php';
ransaRequireAdministrator($dbmy);
ransaRequirePostCsrf('csrf');
ransaTogglePivot($dbmy, 'rol_usuarios', 'cod_rol', 'cod_usuario', 'cod_rol', 'cod_usuario', 'apli_roles.php', 'rol', 'Asignación de usuario actualizada');
