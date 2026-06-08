<?php
class RouterosAPI {
    var $debug = false;
    var $error_num;
    var $error_str;
    var $attempts = 5;
    var $delay = 2;
    var $port = 8728;
    var $timeout = 3;
    var $socket;
    var $connected = false;

    public function connect($ip, $login, $password) {
        for ($attempts = 1; $attempts <= $this->attempts; $attempts++) {
            $this->socket = @fsockopen($ip, $this->port, $this->error_num, $this->error_str, $this->timeout);
            if ($this->socket) {
                socket_set_timeout($this->socket, $this->timeout);
                if ($this->loginWithPassword($login, $password)) {
                    $this->connected = true;
                    return true;
                }
                fclose($this->socket);
            }

            $this->socket = @fsockopen($ip, $this->port, $this->error_num, $this->error_str, $this->timeout);
            if ($this->socket) {
                socket_set_timeout($this->socket, $this->timeout);
                if ($this->loginWithChallenge($login, $password)) {
                    $this->connected = true;
                    return true;
                }
                fclose($this->socket);
            }

            sleep($this->delay);
        }
        return false;
    }

    protected function loginWithPassword($login, $password) {
        $this->write('/login', false);
        $this->write('=name=' . $login, false);
        $this->write('=password=' . $password);
        $response = $this->read(false);

        return isset($response[0]) && $response[0] == '!done';
    }

    protected function loginWithChallenge($login, $password) {
        $this->write('/login');
        $response = $this->read(false);
        if (!isset($response[0]) || $response[0] != '!done' || !isset($response[1])) {
            return false;
        }

        $matches = array();
        if (!preg_match('/=ret=([a-fA-F0-9]+)/', $response[1], $matches)) {
            return false;
        }

        $this->write('/login', false);
        $this->write('=name=' . $login, false);
        $this->write('=response=00' . md5(chr(0) . $password . pack('H*', $matches[1])));
        $response = $this->read(false);

        return isset($response[0]) && $response[0] == '!done';
    }

    public function disconnect() {
        if ($this->connected) {
            fclose($this->socket);
            $this->connected = false;
        }
    }

    public function comm($com, $arr = array()) {
        if (!is_array($arr)) return false;
        $this->write($com, false);
        foreach ($arr as $key => $value) {
            $this->write('=' . $key . '=' . $value, false);
        }
        $this->sendWord('');
        return $this->read();
    }

    protected function write($command, $param = true) {
        if ($command) {
            $data = explode("\n", $command);
            foreach ($data as $com) {
                $com = trim($com);
                $this->sendWord($com);
            }
            if ($param) $this->sendWord('');
        }
    }

    protected function sendWord($word) {
        $length = strlen($word);
        if ($length < 0x80) {
            fwrite($this->socket, chr($length));
        } elseif ($length < 0x4000) {
            $length |= 0x8000;
            fwrite($this->socket, chr(($length >> 8) & 0xFF) . chr($length & 0xFF));
        } elseif ($length < 0x200000) {
            $length |= 0xC00000;
            fwrite($this->socket, chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF));
        }
        fwrite($this->socket, $word);
    }

    protected function readBytes($length) {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->socket, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->socket);
                if (!empty($meta['timed_out']) || feof($this->socket)) {
                    return false;
                }
                continue;
            }
            $data .= $chunk;
        }

        return $data;
    }

    protected function read($parse = true) {
        $response = array();
        $receivedend = false;
        while (!$receivedend) {
            $RESPONSE = '';
            $byte = $this->readBytes(1);
            if ($byte === false || $byte === '') {
                break;
            }

            $BYTE = ord($byte);
            if ($BYTE & 128) {
                if (($BYTE & 192) == 128) {
                    $lengthBytes = $this->readBytes(1);
                    if ($lengthBytes === false) break;
                    $LEN = (($BYTE & 63) << 8) + ord($lengthBytes);
                } else {
                    $lengthBytes = $this->readBytes(2);
                    if ($lengthBytes === false) break;
                    $LEN = (($BYTE & 31) << 16) + (ord($lengthBytes[0]) << 8) + ord($lengthBytes[1]);
                }
            } else {
                $LEN = $BYTE;
            }
            if ($LEN > 0) {
                $RESPONSE = $this->readBytes($LEN);
                if ($RESPONSE === false || $RESPONSE === '') {
                    break;
                }
                $response[] = $RESPONSE;
            }
            if ($RESPONSE == '!done' || $RESPONSE == '!trap') {
                $receivedend = true;
            }
        }
        if ($parse) {
            return $this->parseResponse($response);
        } else {
            return $response;
        }
    }

    protected function parseResponse($response) {
        $result = array();
        $current = null;
        foreach ($response as $word) {
            if ($word == '!re') {
                if ($current !== null) $result[] = $current;
                $current = array();
            } elseif ($word == '!done' || $word == '!trap') {
                if ($current !== null) $result[] = $current;
                break;
            } elseif (substr($word, 0, 1) == '=') {
                $parts = explode('=', substr($word, 1), 2);
                $current[$parts[0]] = isset($parts[1]) ? $parts[1] : '';
            }
        }
        return $result;
    }
}
?>
