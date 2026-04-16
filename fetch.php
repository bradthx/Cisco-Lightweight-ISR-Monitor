<?php
# Copyright (c) 2025 bradthx -- MIT License: https://opensource.org/licenses/MIT
header('Content-Type: application/json');

$configPath = __DIR__ . '/config.local.php';
if (!is_file($configPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'Missing config.local.php']);
    exit;
}

$config = require $configPath;
$HOST = $config['HOST'] ?? null;
$COMM = $config['COMM'] ?? null;

if (!$HOST || !$COMM) {
    http_response_code(500);
    echo json_encode(['error' => 'HOST and COMM must be set in config.local.php']);
    exit;
}

function cleanVal($v){
    if($v === false || $v === null) return null;
    $v = trim($v);
    // strip leading SNMP type labels like "INTEGER:", "Counter64:" etc.
    $v = preg_replace('/^[A-Za-z0-9_\-]+:\s*/', '', $v);
    $v = trim($v, '"');
    // If the whole value is a number, return it as numeric string; otherwise return the full string
    $trimmed = trim($v);
    if(preg_match('/^-?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?$/', $trimmed)){
        return $trimmed;
    }
    return $v;
}

function extractIfNumericSuffix($s){
    if($s === null) return null;
    if(preg_match('/(\d+(?:[\/\.]\d+)*)/', $s, $m)) return $m[1];
    return null;
}

function snmp_real_walk_safe($host,$comm,$oid){
    if(function_exists('snmprealwalk')){
        $r = @snmprealwalk($host,$comm,$oid);
        if(!$r) return [];
        // normalize into oid => value if needed
        if(array_keys($r) === range(0,count($r)-1)){
            $out = [];
            foreach($r as $line){
                if(preg_match('/^([^=]+)=\s*(.*)$/', $line, $m)){
                    $out[trim($m[1])] = trim($m[2]);
                } else {
                    $out[] = $line;
                }
            }
            return $out;
        }
        return $r;
    }
    if(function_exists('snmp2_real_walk')){
        $r = @snmp2_real_walk($host,$comm,$oid);
        if(!$r) return [];
        if(array_keys($r) === range(0,count($r)-1)){
            $out = [];
            foreach($r as $line){
                if(preg_match('/^([^=]+)=\s*(.*)$/', $line, $m)){
                    $out[trim($m[1])] = trim($m[2]);
                } else {
                    $out[] = $line;
                }
            }
            return $out;
        }
        return $r;
    }
    return [];
}

function snmp_walk_safe($host,$comm,$oid){
    if(function_exists('snmpwalk')){
        $r = @snmpwalk($host,$comm,$oid);
        if(!$r) return [];
        if(array_keys($r) === range(0,count($r)-1)){
            $out = [];
            foreach($r as $line){
                if(preg_match('/^([^=]+)=\s*(.*)$/', $line, $m)){
                    $out[trim($m[1])] = trim($m[2]);
                } else {
                    $out[] = $line;
                }
            }
            return $out;
        }
        return $r;
    }
    if(function_exists('snmp2_walk')){
        $r = @snmp2_walk($host,$comm,$oid);
        if(!$r) return [];
        if(array_keys($r) === range(0,count($r)-1)){
            $out = [];
            foreach($r as $line){
                if(preg_match('/^([^=]+)=\s*(.*)$/', $line, $m)){
                    $out[trim($m[1])] = trim($m[2]);
                } else {
                    $out[] = $line;
                }
            }
            return $out;
        }
        return $r;
    }
    return [];
}

function snmp_get_safe($host,$comm,$oid){
    if(function_exists('snmpget')){
        return @snmpget($host,$comm,$oid);
    }
    if(function_exists('snmp2_get')){
        return @snmp2_get($host,$comm,$oid);
    }
    return false;
}

// CPU: try HOST-RESOURCES-MIB hrProcessorLoad
function getCpuPercent($host,$comm){
    // First try Cisco CPU OID (cpmCPUTotalFiveSec or similar)
    $cisco = snmp_walk_safe($host,$comm,'.1.3.6.1.4.1.9.9.109.1.1.1.1.6');
    $vals = [];
    foreach($cisco as $v){ $c = cleanVal($v); if($c!==null && is_numeric($c)) $vals[] = floatval($c); }
    if(count($vals)>0) return round(array_sum($vals)/count($vals),2);

    // Fallback to HOST-RESOURCES-MIB hrProcessorLoad
    $hr = snmp_walk_safe($host,$comm,'.1.3.6.1.2.1.25.3.3.1.2');
    $vals = [];
    foreach($hr as $v) { $c = cleanVal($v); if($c!==null && is_numeric($c)) $vals[] = floatval($c); }
    if(count($vals)>0) return round(array_sum($vals)/count($vals),2);
    return null;
}

// Memory: use CISCO-MEMORY-POOL-MIB (Cisco 3825 specific)
function getMemoryPercent($host,$comm){
    // Try Cisco memory pool OIDs first (most reliable on Cisco 3825)
    $used = snmp_walk_safe($host,$comm,'.1.3.6.1.4.1.9.9.48.1.1.1.5');
    $free = snmp_walk_safe($host,$comm,'.1.3.6.1.4.1.9.9.48.1.1.1.6');
    
    if(count($used) > 0 && count($free) > 0){
        // get first entry from walks
        $usedVal = null;
        $freeVal = null;
        foreach($used as $v){ $c = cleanVal($v); if($c!==null && is_numeric($c)){ $usedVal = floatval($c); break; }}
        foreach($free as $v){ $c = cleanVal($v); if($c!==null && is_numeric($c)){ $freeVal = floatval($c); break; }}
        
        if($usedVal !== null && $freeVal !== null && ($usedVal + $freeVal) > 0){
            $percent = ($usedVal / ($usedVal + $freeVal)) * 100.0;
            return round($percent, 2);
        }
    }

    // Fallback to HOST-RESOURCES-MIB if Cisco MIB unavailable
    $alloc = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.25.2.3.1.4'); // allocationUnits
    $size  = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.25.2.3.1.5'); // size
    $used  = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.25.2.3.1.6'); // used
    $descr = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.25.2.3.1.3'); // descr

    // build by index
    $data = [];
    foreach($alloc as $k=>$v){
        if(preg_match('/\.(\d+)$/',$k,$m)){
            $idx = $m[1];
            $a = cleanVal($v);
            $s = isset($size[$k])?cleanVal($size[$k]):null;
            $u = isset($used[$k])?cleanVal($used[$k]):null;
            $d = isset($descr[$k])?cleanVal($descr[$k]):null;
            $data[$idx] = ['alloc'=>$a,'size'=>$s,'used'=>$u,'descr'=>$d];
        }
    }

    // choose candidate where descr or type suggests memory
    foreach($data as $idx=>$row){
        $descr = strtolower($row['descr'] ?? '');
        if(strpos($descr,'physical')!==false || strpos($descr,'memory')!==false || strpos($descr,'ram')!==false){
            if($row['size'] && $row['used']){
                $percent = (floatval($row['used'])/floatval($row['size']))*100.0;
                return round($percent,2);
            }
        }
    }

    // fallback: pick largest storage entry with numbers
    $best = null; $bestSize = 0;
    foreach($data as $idx=>$row){
        if($row['size'] && $row['used']){
            if(floatval($row['size'])>$bestSize){ $bestSize = floatval($row['size']); $best = $row; }
        }
    }
    if($best){
        return round((floatval($best['used'])/floatval($best['size']))*100.0,2);
    }
    return null;
}

function findIfIndex($host,$comm,$ifName){
    // try ifName first
    $ifNameMap = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.31.1.1.1.1');
    foreach($ifNameMap as $k=>$v){
        $cand = strval(cleanVal($v));
        if($cand === $ifName) { if(preg_match('/\.(\d+)$/',$k,$m)) return $m[1]; }
        // compare numeric suffixes (e.g. Gi0/0 vs GigabitEthernet0/0)
        $s1 = extractIfNumericSuffix($cand);
        $s2 = extractIfNumericSuffix($ifName);
        if($s1 !== null && $s2 !== null && $s1 === $s2){ if(preg_match('/\.(\d+)$/',$k,$m)) return $m[1]; }
    }
    // fallback to ifDescr
    $ifDescr = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.2.2.1.2');
    foreach($ifDescr as $k=>$v){
        $cand = strval(cleanVal($v));
        if($cand === $ifName) { if(preg_match('/\.(\d+)$/',$k,$m)) return $m[1]; }
        $s1 = extractIfNumericSuffix($cand);
        $s2 = extractIfNumericSuffix($ifName);
        if($s1 !== null && $s2 !== null && $s1 === $s2){ if(preg_match('/\.(\d+)$/',$k,$m)) return $m[1]; }
    }
    return null;
}

function getIfCounters($host,$comm,$idx){
    $result = ['in'=>null,'out'=>null,'speed'=>null];
    if(!$idx) return $result;
    // try 64-bit counters first
    $hcIn = snmp_get_safe($host,$comm,".1.3.6.1.2.1.31.1.1.1.6.$idx");
    $hcOut = snmp_get_safe($host,$comm,".1.3.6.1.2.1.31.1.1.1.10.$idx");
    if($hcIn !== false && $hcOut !== false){ $result['in'] = floatval(cleanVal($hcIn)); $result['out'] = floatval(cleanVal($hcOut)); }
    else {
        $in = snmp_get_safe($host,$comm,".1.3.6.1.2.1.2.2.1.10.$idx");
        $out = snmp_get_safe($host,$comm,".1.3.6.1.2.1.2.2.1.16.$idx");
        if($in !== false && $out !== false){ $result['in'] = floatval(cleanVal($in)); $result['out'] = floatval(cleanVal($out)); }
    }

    // If values are missing or zero, try walking the HC tables and pick by index
    if((empty($result['in']) && empty($result['out'])) || ($result['in']===0 && $result['out']===0)){
        $hcInTable = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.31.1.1.1.6');
        $hcOutTable = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.31.1.1.1.10');
        foreach($hcInTable as $k=>$v){
            if(preg_match('/\.(\d+)$/',$k,$m) && intval($m[1])==intval($idx)){
                $result['in'] = floatval(cleanVal($v));
                break;
            }
        }
        foreach($hcOutTable as $k=>$v){
            if(preg_match('/\.(\d+)$/',$k,$m) && intval($m[1])==intval($idx)){
                $result['out'] = floatval(cleanVal($v));
                break;
            }
        }
        // fallback to 32-bit walk if still missing
        if((empty($result['in']) && $result['in']!==0) || (empty($result['out']) && $result['out']!==0)){
            $inTable = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.2.2.1.10');
            $outTable = snmp_real_walk_safe($host,$comm,'.1.3.6.1.2.1.2.2.1.16');
            foreach($inTable as $k=>$v){ if(preg_match('/\.(\d+)$/',$k,$m) && intval($m[1])==intval($idx)){ $result['in'] = floatval(cleanVal($v)); break; } }
            foreach($outTable as $k=>$v){ if(preg_match('/\.(\d+)$/',$k,$m) && intval($m[1])==intval($idx)){ $result['out'] = floatval(cleanVal($v)); break; } }
        }
    }

    // speed: try ifHighSpeed (Mbps) then ifSpeed (bps)
    $high = snmp_get_safe($host,$comm,".1.3.6.1.2.1.31.1.1.1.15.$idx");
    if($high !== false){ $h = floatval(cleanVal($high)); if($h>0) $result['speed'] = $h * 1000000.0; }
    if($result['speed']===null){ $sp = snmp_get_safe($host,$comm,".1.3.6.1.2.1.2.2.1.5.$idx"); if($sp !== false) $result['speed'] = floatval(cleanVal($sp)); }

    return $result;
}

// main
$out = ['cpu'=>null,'memory'=>null,'interfaces'=>[], 'timestamp'=>microtime(true)];

$out['cpu'] = getCpuPercent($HOST,$COMM);
$out['memory'] = getMemoryPercent($HOST,$COMM);

$ifaces = ['GigabitEthernet0/0','GigabitEthernet0/1'];

$now = microtime(true);
foreach($ifaces as $ifn){
    $idx = findIfIndex($HOST,$COMM,$ifn);
    $c = getIfCounters($HOST,$COMM,$idx);
    $curIn = $c['in'] !== null ? $c['in'] : 0;
    $curOut = $c['out'] !== null ? $c['out'] : 0;
    $speed = $c['speed'] !== null ? $c['speed'] : null;

    $out['interfaces'][] = [
        'name'=>$ifn,
        'index'=>$idx,
        'in'=> $curIn,
        'out'=> $curOut,
        'speed'=> $speed,
        'timestamp'=>$now
    ];
}

echo json_encode($out);

?>