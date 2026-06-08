<?php

require_once __DIR__ . '/../routeros_api.class.php';

class MikrotikService {
    public static function formatBytes($bytes) {
        $bytes = (float) $bytes;
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $index = 0;

        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes = $bytes / 1024;
            $index++;
        }

        return round($bytes, $index === 0 ? 0 : 1) . ' ' . $units[$index];
    }

    public static function formatUptime($time) {
        return strtr($time, [
            'w' => 'mgg ',
            'd' => 'hr ',
            'h' => 'jam ',
            'm' => 'mnt ',
            's' => 'dtk',
        ]);
    }

    public static function testConnection($instance) {
        $api = self::client($instance);
        $connected = $api->connect($instance['host'], $instance['username'], $instance['password']);

        if ($connected) {
            $api->disconnect();
        }

        return [
            'connected' => $connected,
            'message' => $connected ? 'Terhubung ke MikroTik.' : 'Belum terhubung ke MikroTik.',
        ];
    }

    public static function getOverview($instance) {
        $api = self::client($instance);
        $result = [
            'connected' => false,
            'message' => 'Belum terhubung ke MikroTik.',
            'identity' => '-',
            'uptime' => '-',
            'version' => '-',
            'board' => '-',
            'cpu_load' => 0,
            'memory_used_percent' => 0,
            'memory_used' => '-',
            'memory_total' => '-',
            'disk_used_percent' => 0,
            'disk_used' => '-',
            'disk_total' => '-',
        ];

        if (!$api->connect($instance['host'], $instance['username'], $instance['password'])) {
            return $result;
        }

        $resources = $api->comm('/system/resource/print', [
            '.proplist' => 'uptime,version,free-memory,total-memory,free-hdd-space,total-hdd-space,cpu-load',
        ]);
        $identities = $api->comm('/system/identity/print', [
            '.proplist' => 'name',
        ]);
        $boards = $api->comm('/system/routerboard/print', [
            '.proplist' => 'model,current-firmware,routerboard',
        ]);
        $api->disconnect();

        $resource = $resources[0] ?? [];
        $identity = $identities[0] ?? [];
        $board = $boards[0] ?? [];

        $totalMemory = (float) ($resource['total-memory'] ?? 0);
        $freeMemory = (float) ($resource['free-memory'] ?? 0);
        $usedMemory = max(0, $totalMemory - $freeMemory);
        $memoryPercent = $totalMemory > 0 ? round(($usedMemory / $totalMemory) * 100, 1) : 0;

        $totalDisk = (float) ($resource['total-hdd-space'] ?? 0);
        $freeDisk = (float) ($resource['free-hdd-space'] ?? 0);
        $usedDisk = max(0, $totalDisk - $freeDisk);
        $diskPercent = $totalDisk > 0 ? round(($usedDisk / $totalDisk) * 100, 1) : 0;

        return [
            'connected' => true,
            'message' => 'Overview MikroTik berhasil dimuat.',
            'identity' => $identity['name'] ?? '-',
            'uptime' => isset($resource['uptime']) ? self::formatUptime($resource['uptime']) : '-',
            'version' => $resource['version'] ?? '-',
            'board' => $board['model'] ?? '-',
            'cpu_load' => (int) ($resource['cpu-load'] ?? 0),
            'memory_used_percent' => $memoryPercent,
            'memory_used' => $totalMemory > 0 ? self::formatBytes($usedMemory) : '-',
            'memory_total' => $totalMemory > 0 ? self::formatBytes($totalMemory) : '-',
            'disk_used_percent' => $diskPercent,
            'disk_used' => $totalDisk > 0 ? self::formatBytes($usedDisk) : '-',
            'disk_total' => $totalDisk > 0 ? self::formatBytes($totalDisk) : '-',
            'firmware' => $board['current-firmware'] ?? '-',
        ];
    }

    public static function getCharts($instance) {
        $api = self::client($instance);
        $result = [
            'connected' => false,
            'message' => 'Belum terhubung ke MikroTik.',
            'sampled_at' => date('c'),
            'health' => [
                'cpu_load' => 0,
                'memory_used_percent' => 0,
                'disk_used_percent' => 0,
            ],
            'pppoe_status' => [
                'online' => 0,
                'offline' => 0,
                'total' => 0,
            ],
            'interfaces' => [],
        ];

        if (!$api->connect($instance['host'], $instance['username'], $instance['password'])) {
            return $result;
        }

        $resources = $api->comm('/system/resource/print', [
            '.proplist' => 'free-memory,total-memory,free-hdd-space,total-hdd-space,cpu-load',
        ]);
        $secrets = $api->comm('/ppp/secret/print', [
            '.proplist' => '.id,name',
        ]);
        $active = $api->comm('/ppp/active/print', [
            '.proplist' => '.id,name',
        ]);
        $interfaces = $api->comm('/interface/print', [
            '.proplist' => '.id,name,type,running,disabled,rx-byte,tx-byte',
        ]);
        $api->disconnect();

        $resource = $resources[0] ?? [];
        $totalMemory = (float) ($resource['total-memory'] ?? 0);
        $freeMemory = (float) ($resource['free-memory'] ?? 0);
        $usedMemory = max(0, $totalMemory - $freeMemory);
        $memoryPercent = $totalMemory > 0 ? round(($usedMemory / $totalMemory) * 100, 1) : 0;

        $totalDisk = (float) ($resource['total-hdd-space'] ?? 0);
        $freeDisk = (float) ($resource['free-hdd-space'] ?? 0);
        $usedDisk = max(0, $totalDisk - $freeDisk);
        $diskPercent = $totalDisk > 0 ? round(($usedDisk / $totalDisk) * 100, 1) : 0;

        $interfaceRows = array_values(array_filter(array_map(function ($row) {
            $name = $row['name'] ?? '';
            $type = $row['type'] ?? '';
            $rxBytes = (float) ($row['rx-byte'] ?? 0);
            $txBytes = (float) ($row['tx-byte'] ?? 0);

            return [
                'id' => $row['.id'] ?? '',
                'name' => $name,
                'type' => $type,
                'running' => ($row['running'] ?? 'false') === 'true',
                'disabled' => ($row['disabled'] ?? 'false') === 'true',
                'rx_bytes' => $rxBytes,
                'tx_bytes' => $txBytes,
                'total_bytes' => $rxBytes + $txBytes,
            ];
        }, $interfaces), function ($row) {
            if (!$row['running'] || $row['disabled']) {
                return false;
            }

            if (strpos($row['name'], '<pppoe-') === 0) {
                return false;
            }

            return !in_array($row['type'], ['pppoe-in', 'pptp-in', 'l2tp-in', 'sstp-in', 'ovpn-in'], true);
        }));

        usort($interfaceRows, function ($a, $b) {
            return $b['total_bytes'] <=> $a['total_bytes'];
        });

        $interfaceRows = array_slice($interfaceRows, 0, 8);

        return [
            'connected' => true,
            'message' => 'Chart data berhasil dimuat.',
            'sampled_at' => date('c'),
            'health' => [
                'cpu_load' => (int) ($resource['cpu-load'] ?? 0),
                'memory_used_percent' => $memoryPercent,
                'disk_used_percent' => $diskPercent,
            ],
            'pppoe_status' => [
                'online' => count($active),
                'offline' => max(0, count($secrets) - count($active)),
                'total' => count($secrets),
            ],
            'interfaces' => array_map(function ($row) {
                unset($row['total_bytes']);
                return $row;
            }, $interfaceRows),
        ];
    }

    public static function getPppoe($instance, $options = []) {
        $api = self::client($instance);
        $page = max(1, (int) ($options['page'] ?? 1));
        $perPage = 30;
        $search = strtolower(trim($options['search'] ?? ''));
        $result = [
            'connected' => false,
            'message' => 'Belum terhubung ke MikroTik.',
            'total_secrets' => 0,
            'total_active' => 0,
            'filtered_active' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 0,
            'pppoe_active' => [],
        ];

        if (!$api->connect($instance['host'], $instance['username'], $instance['password'])) {
            return $result;
        }

        $secrets = $api->comm('/ppp/secret/print', [
            '.proplist' => '.id,name,service,profile,local-address,remote-address,routes,ipv6-routes,comment,disabled,last-logged-out,last-caller-id,last-disconnect-reason,limit-bytes-in,limit-bytes-out',
        ]);
        $active = $api->comm('/ppp/active/print', [
            '.proplist' => '.id,name,service,caller-id,address,uptime,encoding,session-id,limit-bytes-in,limit-bytes-out,radius',
        ]);
        $api->disconnect();
        $secretByName = [];
        foreach ($secrets as $secret) {
            if (isset($secret['name'])) {
                $secretByName[$secret['name']] = $secret;
            }
        }

        $mappedActive = array_map(function ($client) use ($secretByName) {
            $name = isset($client['name']) ? $client['name'] : '-';
            $secret = $secretByName[$name] ?? [];

            return [
                'id' => isset($client['.id']) ? $client['.id'] : '',
                'name' => $name,
                'address' => isset($client['address']) ? $client['address'] : '-',
                'caller_id' => isset($client['caller-id']) ? $client['caller-id'] : '-',
                'service' => isset($client['service']) ? $client['service'] : ($secret['service'] ?? '-'),
                'uptime' => isset($client['uptime']) ? self::formatUptime($client['uptime']) : '-',
                'raw_uptime' => isset($client['uptime']) ? $client['uptime'] : '-',
                'profile' => $secret['profile'] ?? '-',
                'local_address' => $secret['local-address'] ?? '-',
                'remote_address' => $secret['remote-address'] ?? '-',
                'routes' => $secret['routes'] ?? '-',
                'ipv6_routes' => $secret['ipv6-routes'] ?? '-',
                'comment' => $secret['comment'] ?? '-',
                'disabled' => isset($secret['disabled']) ? $secret['disabled'] : '-',
                'last_logged_out' => $secret['last-logged-out'] ?? '-',
                'last_caller_id' => $secret['last-caller-id'] ?? '-',
                'last_disconnect_reason' => $secret['last-disconnect-reason'] ?? '-',
                'encoding' => $client['encoding'] ?? '-',
                'session_id' => $client['session-id'] ?? '-',
                'radius' => $client['radius'] ?? '-',
                'limit_bytes_in' => isset($client['limit-bytes-in']) ? self::formatBytes($client['limit-bytes-in']) : '-',
                'limit_bytes_out' => isset($client['limit-bytes-out']) ? self::formatBytes($client['limit-bytes-out']) : '-',
                'secret_limit_bytes_in' => isset($secret['limit-bytes-in']) ? self::formatBytes($secret['limit-bytes-in']) : '-',
                'secret_limit_bytes_out' => isset($secret['limit-bytes-out']) ? self::formatBytes($secret['limit-bytes-out']) : '-',
            ];
        }, $active);

        if ($search !== '') {
            $mappedActive = array_values(array_filter($mappedActive, function ($client) use ($search) {
                $haystack = strtolower(
                    $client['name'] . ' ' .
                    $client['address'] . ' ' .
                    $client['caller_id']
                );

                return strpos($haystack, $search) !== false;
            }));
        }

        $filteredActive = count($mappedActive);
        $totalPages = $filteredActive > 0 ? (int) ceil($filteredActive / $perPage) : 0;
        if ($totalPages > 0 && $page > $totalPages) {
            $page = $totalPages;
        }

        $offset = ($page - 1) * $perPage;
        $pagedActive = array_slice($mappedActive, $offset, $perPage);

        return [
            'connected' => true,
            'message' => 'Terhubung ke MikroTik.',
            'total_secrets' => count($secrets),
            'total_active' => count($active),
            'filtered_active' => $filteredActive,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'pppoe_active' => $pagedActive,
        ];
    }

    protected static function client($instance) {
        $api = new RouterosAPI();
        $api->attempts = 1;
        $api->timeout = 8;
        $api->delay = 0;
        $api->port = (int) $instance['port'];

        return $api;
    }
}
