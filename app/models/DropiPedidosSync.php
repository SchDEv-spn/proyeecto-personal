<?php

/**
 * Lleva a los pedidos de la landing (tabla pedidos) lo que dice Dropi (dropi_ordenes): estado, guía y a qué
 * orden corresponde cada uno. Corre después de cada actualización desde Dropi ("Actualizar ahora"/cron y la
 * importación del Excel).
 *
 * Qué orden es de cada pedido:
 *  1. la que tiene su número (pedidos.dropi_order_id), que deja la app al enviar el pedido a Dropi;
 *  2. si la orden se escribió a mano en Dropi, por el teléfono (últimos 8 dígitos): creada el mismo día del
 *     pedido o hasta 14 días después. El número queda guardado en el pedido, así un «Confirmado» posterior
 *     no crea la orden repetida en Dropi.
 *
 * Qué estado queda:
 *  - nunca se devuelve un pedido hacia atrás (si lo marcaron "entregado" a mano y Dropi va en "enviado", se queda);
 *  - "cancelado" y "devolución" de Dropi → cancelado (los pedidos no tienen "devolución"; dropi_estado la recuerda);
 *  - un pedido cancelado a mano no se toca;
 *  - lo que Seguimiento no sabe clasificar ("otro") no cambia el estado.
 *
 * Una orden cancelada que el pedido ya soltó para volver a hacerse (Pedido::soltarOrdenDropi) no es de nadie.
 */
class DropiPedidosSync extends Model
{
    private const ORDEN_ESTADOS = ['nuevo' => 0, 'contactado' => 1, 'confirmado' => 2, 'enviado' => 3, 'en_oficina' => 4, 'entregado' => 5];
    /** Estados de Dropi con los que la orden ya no va a llegar. */
    private const MUERTAS = ['cancelado', 'devolucion'];
    private const DIAS_DESPUES = 14;
    private const MAX_INT = 2147483647; // pedidos.dropi_order_id es INT

    /** Como ejecutar(), pero si algo falla no tumba la actualización de Dropi que la llamó (devuelve null). */
    public static function ejecutarSinRomper(): ?int
    {
        try {
            return (new self())->ejecutar();
        } catch (\Throwable $e) {
            error_log('[DropiPedidosSync] ' . $e->getMessage());
            return null;
        }
    }

    /** @return int cuántos pedidos cambiaron de estado */
    public function ejecutar(): int
    {
        new Pedido();     // columnas de pedidos (entre ellas dropi_estado)
        new DropiOrden(); // tablas de Dropi

        $pedidos = $this->db->query('
            SELECT id, telefono, created_at, estado, producto_id, numero_guia, dropi_order_id, dropi_estado, dropi_ordenes_viejas
            FROM pedidos ORDER BY created_at, id
        ')->fetchAll(PDO::FETCH_ASSOC);
        if (!$pedidos) return 0;

        $ordenes = $this->db->query('SELECT id, dropi_id, telefono, fecha_pedido, estado, guia FROM dropi_ordenes')->fetchAll(PDO::FETCH_ASSOC);
        if (!$ordenes) return 0;

        $productos = [];
        foreach ($this->db->query('SELECT orden_id, producto_id FROM dropi_orden_lineas WHERE producto_id IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $productos[(int)$l['orden_id']][] = (int)$l['producto_id'];
        }
        foreach ($ordenes as &$o) $o['productos'] = $productos[(int)$o['id']] ?? [];
        unset($o);

        $cambios = self::calcular($pedidos, $ordenes);
        if (!$cambios) return 0;

        $previo = array_column($pedidos, 'estado', 'id');
        $ordenPrevia = array_column($pedidos, 'dropi_order_id', 'id');
        $estados = 0;
        $this->db->beginTransaction();
        try {
            foreach ($cambios as $id => $c) {
                $sets = [];
                $params = [':id' => $id, ':previo' => $previo[$id], ':orden_previa' => $ordenPrevia[$id]];
                foreach ($c as $columna => $valor) {
                    $sets[] = "{$columna} = :{$columna}";
                    $params[":{$columna}"] = $valor;
                }
                // Si alguien cambió el pedido (o se está enviando a Dropi) mientras tanto, se deja para la próxima.
                $guarda = array_key_exists('dropi_order_id', $c) ? ' AND dropi_syncing = 0' : '';
                $stmt = $this->db->prepare('UPDATE pedidos SET ' . implode(', ', $sets) . " WHERE id = :id AND estado = :previo AND dropi_order_id <=> :orden_previa{$guarda}");
                $stmt->execute($params);
                if (isset($c['estado']) && $stmt->rowCount() > 0) $estados++;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $estados;
    }

    /* ─────────────────────────────  Cálculo (sin base de datos)  ───────────────────────────── */

    /**
     * Lo que hay que escribir en cada pedido (solo las columnas que cambian).
     *
     * @param  array<int, array<string,mixed>> $pedidos id, telefono, created_at, estado, producto_id, numero_guia, dropi_order_id, dropi_estado
     * @param  array<int, array<string,mixed>> $ordenes id, dropi_id, telefono, fecha_pedido, estado, guia, productos (ids de la tienda)
     * @return array<int, array<string,mixed>> columnas nuevas por id de pedido
     */
    public static function calcular(array $pedidos, array $ordenes): array
    {
        $porId = array_column($pedidos, null, 'id');
        $out = [];
        foreach (self::emparejar($pedidos, $ordenes) as $id => $o) {
            $p = $porId[$id];
            if (self::canceladoAMano($p)) continue;

            $deDropi = (string)$o['estado'];
            $marca   = (string)($p['dropi_estado'] ?? '');
            $muerta  = in_array($deDropi, self::MUERTAS, true);
            $destino = $deDropi === 'devolucion' ? 'cancelado'
                : (isset(self::ORDEN_ESTADOS[$deDropi]) || $deDropi === 'cancelado' ? $deDropi : null);

            $c = [];
            if ($destino !== null) {
                if ($muerta) {
                    // Solo la primera vez que Dropi lo dice: si después alguien lo reactiva a mano, se respeta.
                    $aplicar = $marca !== $deDropi;
                } elseif ($p['estado'] === 'cancelado') {
                    $aplicar = true; // lo canceló esta sincronización y ahora hay una orden viva
                } else {
                    $aplicar = self::ORDEN_ESTADOS[$destino] > (self::ORDEN_ESTADOS[$p['estado']] ?? -1);
                }
                if ($aplicar && $destino !== $p['estado']) $c['estado'] = $destino;
            }
            // Un cancelado con una orden viva sin clasificar conserva la marca, para poder revivirlo después.
            if ($deDropi !== $marca && ($destino !== null || $p['estado'] !== 'cancelado')) $c['dropi_estado'] = $deDropi;

            if (!$muerta) {
                $guia = mb_substr((string)$o['guia'], 0, 50);
                if ($guia !== '' && $guia !== (string)$p['numero_guia']) $c['numero_guia'] = $guia;

                $dropiId = (string)$o['dropi_id'];
                if ($dropiId !== (string)$p['dropi_order_id'] && (int)$dropiId <= self::MAX_INT) {
                    $c['dropi_order_id'] = (int)$dropiId;
                    $c['dropi_sync_error'] = null; // ya está en Dropi: el aviso de error anterior sobra
                }
            }
            if ($c) $out[(int)$id] = $c;
        }
        return $out;
    }

    /**
     * Qué orden de Dropi es la de cada pedido (una orden la tiene un solo pedido).
     *
     * @return array<int, array<string,mixed>> orden por id de pedido
     */
    public static function emparejar(array $pedidos, array $ordenes): array
    {
        $viejas = array_merge([], ...array_map([Pedido::class, 'ordenesViejas'], array_values($pedidos)));
        if ($viejas) $ordenes = array_filter($ordenes, fn($o) => !in_array((string)$o['dropi_id'], $viejas, true));

        $porDropiId = array_column($ordenes, null, 'dropi_id');
        $porTel = [];
        foreach ($ordenes as $o) $porTel[DropiOrden::sufijo((string)$o['telefono'])][] = $o;
        unset($porTel['']);

        $pares = [];
        $usadas = [];

        // 1) El número de orden que ya tiene el pedido.
        foreach ($pedidos as $p) {
            $did = (string)($p['dropi_order_id'] ?? '');
            if ($did !== '' && $did !== '0' && isset($porDropiId[$did]) && !isset($usadas[$did])) {
                $pares[(int)$p['id']] = $porDropiId[$did];
                $usadas[$did] = true;
            }
        }

        // 2) Si esa orden murió y el mismo cliente tiene otra viva posterior, es la que la reemplazó.
        foreach ($pedidos as $p) {
            $vieja = $pares[(int)$p['id']] ?? null;
            if ($vieja === null || !in_array($vieja['estado'], self::MUERTAS, true) || self::canceladoAMano($p)) continue;

            $nueva = null;
            foreach ($porTel[DropiOrden::sufijo((string)$p['telefono'])] ?? [] as $o) {
                if (isset($usadas[$o['dropi_id']]) || in_array($o['estado'], self::MUERTAS, true)) continue;
                if (self::producto($o, $p) === 2) continue;
                $dif = strtotime((string)$o['fecha_pedido']) - strtotime((string)$vieja['fecha_pedido']);
                if ($dif < 0 || $dif > self::DIAS_DESPUES * 86400) continue;
                if ($nueva === null || $o['fecha_pedido'] > $nueva['fecha_pedido']) $nueva = $o;
            }
            if ($nueva !== null) {
                $pares[(int)$p['id']] = $nueva;
                $usadas[$nueva['dropi_id']] = true;
            }
        }

        // 3) Las escritas a mano, por teléfono. Primero las vivas: una cancelada no le quita el pedido a otra.
        $sinNumero = [];
        foreach ($pedidos as $p) {
            $did = (string)($p['dropi_order_id'] ?? '');
            if (($did !== '' && $did !== '0') || self::canceladoAMano($p)) continue;
            $sinNumero[DropiOrden::sufijo((string)$p['telefono'])][] = $p;
        }

        $libres = array_filter($ordenes, fn($o) => !isset($usadas[$o['dropi_id']]) && $o['fecha_pedido'] !== null);
        usort($libres, fn($a, $b) => [in_array($a['estado'], self::MUERTAS, true), $a['fecha_pedido'], (int)$a['id']]
                                 <=> [in_array($b['estado'], self::MUERTAS, true), $b['fecha_pedido'], (int)$b['id']]);

        foreach ($libres as $o) {
            $tel = DropiOrden::sufijo((string)$o['telefono']);
            $mejor = null;
            $clave = null;
            foreach ($sinNumero[$tel] ?? [] as $p) {
                if (isset($pares[(int)$p['id']]) || !self::puedeSerDe($o, $p)) continue;
                // Una cancelada no cuenta si el pedido tiene (o tuvo) una orden viva.
                if (in_array($o['estado'], self::MUERTAS, true) && self::hayViva($porTel[$tel] ?? [], $p)) continue;

                $c = [self::producto($o, $p), abs(strtotime((string)$o['fecha_pedido']) - strtotime((string)$p['created_at']))];
                if ($clave === null || $c < $clave) {
                    $mejor = $p;
                    $clave = $c;
                }
            }
            if ($mejor !== null) $pares[(int)$mejor['id']] = $o;
        }
        return $pares;
    }

    /** ¿Puede esta orden ser la del pedido? Mismo día o hasta 14 días después. */
    private static function puedeSerDe(array $o, array $p): bool
    {
        $orden  = strtotime((string)$o['fecha_pedido']);
        $pedido = strtotime((string)$p['created_at']);
        if ($orden === false || $pedido === false) return false;
        // Se compara el día, no la hora: el Excel puede traer la fecha sin hora.
        if (substr((string)$o['fecha_pedido'], 0, 10) < substr((string)$p['created_at'], 0, 10)) return false;
        if ($orden > $pedido + self::DIAS_DESPUES * 86400) return false;
        // Con otro producto solo vale si se creó después de pedir (le ofrecieron otra cosa) y no está muerta.
        if (self::producto($o, $p) === 2 && ($orden < $pedido || in_array($o['estado'], self::MUERTAS, true))) return false;
        return true;
    }

    private static function hayViva(array $ordenesDelTelefono, array $p): bool
    {
        foreach ($ordenesDelTelefono as $o) {
            if (!in_array($o['estado'], self::MUERTAS, true) && self::puedeSerDe($o, $p) && self::producto($o, $p) !== 2) return true;
        }
        return false;
    }

    /** 0 = mismo producto, 1 = no se sabe (sin emparejar en Seguimiento), 2 = otro producto. */
    private static function producto(array $o, array $p): int
    {
        if (empty($o['productos'])) return 1;
        return in_array((int)$p['producto_id'], $o['productos'], true) ? 0 : 2;
    }

    /** Cancelado por una persona (no por esta sincronización, que deja anotado el motivo en dropi_estado). */
    private static function canceladoAMano(array $p): bool
    {
        return $p['estado'] === 'cancelado' && !in_array((string)($p['dropi_estado'] ?? ''), self::MUERTAS, true);
    }
}
