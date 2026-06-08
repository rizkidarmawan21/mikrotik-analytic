<?php

require_once __DIR__ . '/../routeros_api.class.php';

class MikrotikService {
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
            '.proplist' => '.id,name',
        ]);
        $active = $api->comm('/ppp/active/print', [
            '.proplist' => 'name,address,caller-id,uptime',
        ]);
        $api->disconnect();
        $mappedActive = array_map(function ($client) {
            return [
                'name' => isset($client['name']) ? $client['name'] : '-',
                'address' => isset($client['address']) ? $client['address'] : '-',
                'caller_id' => isset($client['caller-id']) ? $client['caller-id'] : '-',
                'uptime' => isset($client['uptime']) ? self::formatUptime($client['uptime']) : '-',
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
