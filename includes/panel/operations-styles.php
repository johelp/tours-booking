<?php defined('ABSPATH') || exit; ?>
<style>
.tfe{max-width:980px;margin:auto;color:#163738;overflow-wrap:anywhere}
.tfe .row,.tfe nav{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.tfe nav{justify-content:space-between}
.tfe article,.tfe details{background:white;border:1px solid #d6e5e3;border-radius:16px;padding:14px;margin:12px 0}
.tfe summary,.tfe button,.tfe nav a{min-height:44px;display:flex;align-items:center;cursor:pointer;font-weight:650;color:#086456}
.tfe button,.tfe nav a{padding:10px 14px;border:0;border-radius:12px;background:#e3f3ec;text-decoration:none}
.tfe button.save{background:#086456;color:white}
.tfe label{display:grid;gap:5px;font-weight:600;min-width:0}
.tfe input:not([type=hidden]){min-width:0;width:100%;max-width:100%;box-sizing:border-box;font:inherit;font-size:16px;padding:8px;min-height:46px;border:1px solid #abc7bf;border-radius:9px}
.tfe .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;margin:12px 0}
.tfe .links{max-height:220px;overflow:auto}
.tfe .links label{display:flex;align-items:center;min-height:46px}
.tfe .links input[type=checkbox]{width:22px;height:22px;min-height:22px;flex-shrink:0;accent-color:#086456}
.tfe img{width:64px;height:64px;object-fit:cover;border-radius:12px}
.tfe .event{padding:12px 0;border-top:1px solid #d6e5e3;justify-content:space-between}
.tfe .alert{color:#982f16;font-weight:bold}
.tfe progress{width:100%;accent-color:#087760;height:14px}
.tfe select{width:100%;min-width:0;min-height:46px;max-width:100%;box-sizing:border-box;font-size:16px;border:1px solid #abc7bf;border-radius:10px;padding:8px}
.tfe form{min-width:0}
.tfe label + button,.tfe label + .row{margin-top:10px}
.tfe summary{line-height:1.55}
.tfe .event strong{font-variant-numeric:tabular-nums}
.tfe .event form{max-width:100%}
.tfe details[open] summary{margin-bottom:10px}
</style>
