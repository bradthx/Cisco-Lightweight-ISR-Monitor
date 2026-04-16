<?php
# Copyright (c) 2026 bradthx -- MIT License: https://opensource.org/licenses/MIT
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width,initial-scale=1" />
	<title>Cisco 3825 SNMP Dashboard</title>
	<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background: #0d1117;
      color: #c9d1d9;
      padding: 20px;
    }
    h1 { font-size: 24px; margin-bottom: 8px; color: #58a6ff; }
    .subtitle { font-size: 14px; color: #8b949e; margin-bottom: 20px; }
    
    .container {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      max-width: 1400px;
      margin: 0 auto;
    }

    .column-left {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }

    .column-right {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }

    .card {
      background: #161b22;
      border: 1px solid #30363d;
      border-radius: 8px;
      padding: 16px;
    }

    .card h3 {
      font-size: 14px;
      color: #79c0ff;
      margin-bottom: 12px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .chart-container {
      position: relative;
      height: 180px;
    }

    .metric-box {
      background: #0d1117;
      border: 1px solid #30363d;
      border-radius: 8px;
      padding: 20px;
      text-align: center;
    }

    .metric-label {
      font-size: 12px;
      color: #8b949e;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 8px;
    }

    .metric-value {
      font-size: 36px;
      font-weight: 600;
      color: #58a6ff;
      font-family: 'Monaco', 'Courier New', monospace;
    }

    .metric-unit {
      font-size: 14px;
      color: #8b949e;
      margin-left: 4px;
    }

    .stats-line {
      font-size: 12px;
      color: #8b949e;
      margin-top: 8px;
      font-family: 'Monaco', monospace;
    }

    canvas {
      max-height: 100%;
    }

    @media (max-width: 1024px) {
      .container {
        grid-template-columns: 1fr;
      }
    }
  </style>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body>
  <h1>Cisco 3825 SNMP Dashboard</h1>
  <p class="subtitle">192.168.7.2 (rileygoose) • Polling every 3s</p>

  <div class="container">
    <div class="column-left">
      <!-- CPU Chart -->
      <div class="card">
        <h3>CPU Usage</h3>
        <div class="chart-container">
          <canvas id="cpuChart"></canvas>
        </div>
        <div id="cpuStats" class="stats-line"></div>
      </div>

      <!-- GigabitEthernet 0/0 Bandwidth -->
      <div class="card">
        <h3>GigabitEthernet0/0 Bandwidth</h3>
        <div class="chart-container">
          <canvas id="if0Chart"></canvas>
        </div>
        <div id="if0Stats" class="stats-line"></div>
      </div>

      <!-- GigabitEthernet 0/1 Bandwidth -->
      <div class="card">
        <h3>GigabitEthernet0/1 Bandwidth</h3>
        <div class="chart-container">
          <canvas id="if1Chart"></canvas>
        </div>
        <div id="if1Stats" class="stats-line"></div>
      </div>
    </div>

    <div class="column-right">
      <!-- Memory Utilization Gauge -->
      <div class="card">
        <div class="metric-box">
          <div class="metric-label">Memory Utilization</div>
          <div>
            <span class="metric-value" id="memValue">--</span><span class="metric-unit">%</span>
          </div>
        </div>
      </div>

      <!-- CPU Utilization Gauge -->
      <div class="card">
        <div class="metric-box">
          <div class="metric-label">CPU Utilization</div>
          <div>
            <span class="metric-value" id="cpuValue">--</span><span class="metric-unit">%</span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
  const POLL_MS = 3000;

  // create charts
  const cpuCtx = document.getElementById('cpuChart');
  const cpuChart = new Chart(cpuCtx, {
    type:'line',
    data:{labels:[],datasets:[{label:'CPU %',borderColor:'#58a6ff',backgroundColor:'rgba(88,166,255,0.1)',data:[],tension:0.3}]},
    options:{animation:false,responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{min:0,max:100,grid:{color:'#30363d'},ticks:{color:'#8b949e'}},x:{grid:{color:'#30363d'},ticks:{color:'#8b949e'}}}}
  });

  function makeIfChart(canvas){
    return new Chart(canvas,{
      type:'line',
      data:{labels:[],datasets:[{label:'in',borderColor:'#79c0ff',backgroundColor:'rgba(121,192,255,0.1)',data:[],tension:0.3},{label:'out',borderColor:'#56d364',backgroundColor:'rgba(86,211,100,0.1)',data:[],tension:0.3}]},
      options:{animation:false,responsive:true,maintainAspectRatio:false,plugins:{legend:{display:true,labels:{color:'#8b949e',font:{size:11}}}},scales:{y:{beginAtZero:true,grid:{color:'#30363d'},ticks:{color:'#8b949e'}},x:{grid:{color:'#30363d'},ticks:{color:'#8b949e'}}}}
    });
  }

  const if0Chart = makeIfChart(document.getElementById('if0Chart'));
  const if1Chart = makeIfChart(document.getElementById('if1Chart'));

  // track history for rate smoothing
  const ifaceHistory = {};

  function getMovingAvg(rates){
    if(!rates || rates.length===0) return 0;
    const avg = rates.reduce((a,b)=>a+b,0)/rates.length;
    return Math.max(0, avg);
  }

  async function poll(){
    try{
      const res = await fetch('fetch.php');
      const j = await res.json();

      // CPU
      if(j.cpu !== null && j.cpu !== undefined){
        cpuChart.data.labels.push('');
        cpuChart.data.datasets[0].data.push(parseFloat(j.cpu));
        if(cpuChart.data.labels.length>60){cpuChart.data.labels.shift();cpuChart.data.datasets[0].data.shift();}
        cpuChart.update('none');
        document.getElementById('cpuStats').innerText = `Current: ${parseFloat(j.cpu).toFixed(2)}%`;
        document.getElementById('cpuValue').innerText = j.cpu.toFixed(1);
      }

      // Memory
      if(j.memory !== null && j.memory !== undefined){
        document.getElementById('memValue').innerText = j.memory.toFixed(1);
      }

      // Interfaces
      (j.interfaces||[]).forEach((it, idx)=>{
        const key = it.index !== null ? ('idx_'+it.index) : ('name_'+it.name);
        const curIn = Number(it.in || 0);
        const curOut = Number(it.out || 0);
        const curTs = Number(it.timestamp || 0);

        if(!ifaceHistory[key]){
          ifaceHistory[key] = {prev_in: curIn, prev_out: curOut, prev_ts: curTs, rate_history_in: [], rate_history_out: []};
        }

        const hist = ifaceHistory[key];
        const dt = curTs - hist.prev_ts;

        let inMbps = 0, outMbps = 0;
        if(dt > 0.5){
          let deltaIn = curIn - hist.prev_in;
          let deltaOut = curOut - hist.prev_out;

          if(deltaIn < 0){
            if(hist.prev_in < 4294967295) deltaIn += 4294967296; else deltaIn += 18446744073709551616;
          }
          if(deltaOut < 0){
            if(hist.prev_out < 4294967295) deltaOut += 4294967296; else deltaOut += 18446744073709551616;
          }

          if(deltaIn >= 0){ inMbps = (deltaIn * 8) / dt / 1e6; }
          if(deltaOut >= 0){ outMbps = (deltaOut * 8) / dt / 1e6; }

          hist.rate_history_in.push(inMbps);
          hist.rate_history_out.push(outMbps);
          if(hist.rate_history_in.length > 3){ hist.rate_history_in.shift(); }
          if(hist.rate_history_out.length > 3){ hist.rate_history_out.shift(); }

          hist.prev_in = curIn;
          hist.prev_out = curOut;
          hist.prev_ts = curTs;
        }

        const smoothedInMbps = getMovingAvg(hist.rate_history_in);
        const smoothedOutMbps = getMovingAvg(hist.rate_history_out);

        const chart = (idx===0)?if0Chart:if1Chart;
        chart.data.labels.push('');
        chart.data.datasets[0].data.push(smoothedInMbps);
        chart.data.datasets[1].data.push(smoothedOutMbps);
        if(chart.data.labels.length>60){chart.data.labels.shift();chart.data.datasets.forEach(ds=>ds.data.shift());}
        chart.update('none');

        const statsDiv = document.getElementById(idx===0?'if0Stats':'if1Stats');
        statsDiv.innerText = `↓ ${smoothedInMbps.toFixed(2)} Mbps  •  ↑ ${smoothedOutMbps.toFixed(2)} Mbps  •  ${formatSpeed(it.speed)}`;
      });
    }catch(e){
      console.error('poll error',e);
    }
  }

  function formatSpeed(bps){
    if(!bps) return 'unknown';
    if(bps>=1e9) return (bps/1e9).toFixed(2)+' Gbps';
    if(bps>=1e6) return (bps/1e6).toFixed(2)+' Mbps';
    if(bps>=1e3) return (bps/1e3).toFixed(2)+' Kbps';
    return bps+' bps';
  }

  poll();
  setInterval(poll, POLL_MS);
  </script>
</body>
</html>
