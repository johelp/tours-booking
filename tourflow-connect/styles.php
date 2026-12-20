<?php
namespace TourFlowConnect;
defined( 'ABSPATH' ) || exit;
?>
<style>
.tfc #tfc-site{scroll-margin-top:70px}.tfc #tfc-site summary{min-height:44px;padding:12px 0;font-weight:650;cursor:pointer}.tfc #tfc-site p{margin:8px 0}.tfc .tfc-check{display:flex;align-items:flex-start;gap:10px;font-size:14px;line-height:1.55}.tfc .tfc-check input{width:20px;height:20px;flex-shrink:0}
.tfc .tfc-departure{border-top:1px solid #d5e5e2;padding:6px 0}.tfc .tfc-departure a{display:inline-flex;align-items:center;min-height:44px;padding:0 12px;border-radius:10px;background:#e6f3f1;color:#075b4c;font-weight:650;text-decoration:none}
.tfc #tfc-viator{scroll-margin-top:70px}.tfc #tfc-viator summary{min-height:44px;padding:12px 0;cursor:pointer;font-weight:650}.tfc #tfc-viator .box{margin:0;min-width:0}.tfc #tfc-viator h2{margin-top:16px}.tfc #tfc-viator .chip{margin:4px 0}
.tfc .tfc-status{margin:16px 0;padding:16px;border-radius:18px;background:#e6f3f1}
.tfc .tfc-status .box{margin:0;min-width:0;padding:14px}
.tfc .tfc-status .line{margin-bottom:6px}
.tfc .tfc-status summary,.tfc .tfc-status a{color:#085957;display:flex;align-items:center;min-height:44px;font-weight:600;cursor:pointer}
.tfc .tfc-status summary{display:list-item;padding:12px 0}
.tfc .tfc-status ul{font-size:14px;padding-left:18px;margin:0;line-height:1.55}
.tfc{max-width:980px;margin:auto;color:#163536;overflow-wrap:anywhere}
.tfc *{box-sizing:border-box}
.tfc h1,.tfc h2,.tfc p{margin:0;line-height:1.4}
.tfc h1{font-size:28px;letter-spacing:-.6px}
.tfc h2{font-size:18px}
.tfc p,.tfc small{color:#516565;font-size:14px}
.tfc .head,.tfc .line{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.tfc .box{padding:18px;margin:14px 0;border-radius:16px;background:white;border:1px solid #d5e5e2}
.tfc .chip{display:inline-block;font-size:12px;font-weight:700;border-radius:10px;padding:6px 10px;background:#d7f6e8;color:#10563f}
.tfc .warn{background:#fff0d9;color:#794115}
.tfc .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:14px;margin:14px 0}
.tfc .grid label{display:grid;gap:6px;min-width:0;font-size:14px;font-weight:600}
.tfc .grid .wide{grid-column:1/-1}
.tfc .grid :is(input,select),.tfc input[type=search]{border:1px solid #bacfcd;border-radius:9px;font-size:16px;min-height:46px;padding:8px 10px;width:100%;max-width:100%;min-width:0;background-color:white;color:inherit}
.tfc input[type=search]{margin:12px 0 0}
.tfc .actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:12px 0 0}
.tfc .actions :is(button,a){display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:8px 12px;border:1px solid #b6d6d1;color:#075b4c;background:white;text-decoration:none;border-radius:10px;font-size:14px;font-weight:650;cursor:pointer}
.tfc .actions .primary{background:#075b4c;color:white;border-color:#075b4c}
.tfc .actions .remove{color:#9e342b}
.tfc article h3{margin:0;font-size:17px}
.tfc article p{margin:10px 0}
.tfc article code{white-space:normal;font-size:14px;background:#eef5f4;border-radius:5px;padding:2px 4px}
.tfc #tfc-form{scroll-margin-top:70px}
.tfc article[hidden]{display:none}
@media(max-width:520px){.tfc .box{padding:14px}.tfc .actions>*{flex:1}.tfc .actions .primary{flex-basis:100%}}
</style>
