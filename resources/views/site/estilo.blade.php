{{-- Estilo da página inicial, embutido para a primeira tela não esperar outro arquivo. --}}
<style>
:root{color-scheme:light;--pri:#322d30;--onpri:#ffeee7;--acc:#dca18a;--onacc:#2b130b;--cobre:#8c4a33;--es-cobre:#8c4a33;--side:#242123;--soft:#eedcd4;--bg:#f3f0ef;--ink:#221f20;--mut:#564e4e;--ok:#23694a}
*{box-sizing:border-box;min-width:0}html{scroll-behavior:smooth;scroll-padding-top:84px}
body{margin:0;background:var(--bg);color:var(--ink);font:400 17px/1.55 Figtree,system-ui,sans-serif;overflow-x:clip;-webkit-font-smoothing:antialiased}
h1,h2,h3,p,ul,dl,dd,figure{margin:0;padding:0}ul{list-style:none}img,svg{max-width:100%}a{color:inherit}
h1,h2{font-weight:500;letter-spacing:-.025em;line-height:1.06;text-wrap:balance}h2{font-size:clamp(1.9rem,4vw,3rem)}h3{font-weight:600;font-size:1.15rem;line-height:1.3}
p{text-wrap:pretty}.wrap{width:min(1180px,100% - 40px);margin-inline:auto}
.bt{display:inline-flex;align-items:center;justify-content:center;min-height:50px;padding:.6rem 1.6rem;border-radius:99px;font-weight:600;text-decoration:none;background:var(--pri);color:var(--onpri);border:1.5px solid var(--pri);transition:transform .2s,background .2s;white-space:nowrap}
.bt:hover{transform:translateY(-2px)}.bt.l{background:transparent;color:var(--ink);border-color:rgb(34 31 32/.35)}.bt.l:hover{background:rgb(255 255 255/.55)}
:focus-visible{outline:3px solid var(--cobre);outline-offset:3px}
.topo{position:sticky;top:0;z-index:20}.topo .wrap{display:flex;align-items:center;gap:1.8rem;min-height:76px}
.marca{display:flex;min-height:44px;align-items:center;gap:.65rem;text-decoration:none;margin-right:auto;color:var(--ink)}.marca>img{width:42px;height:42px;border-radius:50%;box-shadow:0 0 0 3px rgb(255 255 255/.6)}.marca svg{height:1.5rem!important}
.topo nav a:not(.bt){text-decoration:none;font-weight:500;font-size:1rem;padding:.7rem 0}.topo nav{display:flex;gap:1.6rem;align-items:center}.topo .bt{min-height:44px;padding:.35rem 1.35rem}
.acoes{display:flex;flex-wrap:wrap;gap:.75rem}
details{border-bottom:1px solid rgb(34 31 32/.16)}summary{cursor:pointer;font-weight:600;padding:1.15rem 2rem 1.15rem 0;position:relative;list-style:none;font-size:1.08rem}summary::-webkit-details-marker{display:none}summary::after{content:"+";position:absolute;right:.2rem;top:.8rem;font-size:1.5rem;font-weight:400;color:var(--cobre)}details[open] summary::after{content:"–"}details p{padding:0 2rem 1.3rem 0;color:var(--mut);max-width:62ch}
footer{padding:2.2rem 0;font-size:.95rem;color:var(--mut)}footer .wrap{display:flex;flex-wrap:wrap;gap:1rem 2rem;align-items:center}footer a{padding:.6rem 0}.nota{margin-right:auto}
@media(max-width:760px){.topo nav a:not(.bt){display:none}.topo .wrap{min-height:66px}.acoes .bt{flex:1 1 auto}}
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;scroll-behavior:auto!important}}
body{background:#fff}.topo{transition:background .25s}.topo.r{background:rgb(251 238 232/.95)}
.hero{margin-top:-76px;overflow:hidden;position:relative;background:radial-gradient(38% 50% at 50% 66%,#fffaf7 0,transparent 80%),radial-gradient(55% 55% at 8% 28%,#f8d8ca 0,transparent 72%),radial-gradient(50% 55% at 95% 22%,#f3dcdd 0,transparent 72%),linear-gradient(#fcf1ec,#f3d2c4)}
@media(prefers-reduced-motion:no-preference){.pt{transform-origin:0 0;animation:ab 2.2s var(--d) both,re 4.2s calc(2.2s + var(--d)) ease-in-out infinite alternate}}
@keyframes ab{from{transform:rotate(calc(var(--a)*.05)) scale(calc(var(--e)*.3));animation-timing-function:cubic-bezier(.2,.7,.3,1)}30%{transform:rotate(calc(var(--a)*.05)) scale(calc(var(--e)*.72));animation-timing-function:cubic-bezier(.35,0,.25,1)}to{transform:rotate(var(--a)) scale(var(--e))}}
@keyframes re{from{transform:rotate(var(--a)) scale(var(--e))}to{transform:rotate(calc(var(--a)*.96)) scale(calc(var(--e)*1.012))}}
.v{background:rgb(255 255 255/.93);border-radius:26px;padding:1.1rem 1.25rem;text-align:left;box-shadow:0 18px 44px rgb(140 74 51/.17)}
.v small{display:block;color:var(--mut);font-size:.9rem;line-height:1.35}.v b{font-weight:600}.li{display:flex;align-items:center;gap:.75rem}.li>div{flex:1}.li+.li{margin-top:.8rem;padding-top:.8rem;border-top:1px solid #f0e4de}
.av{flex:none;width:46px;height:46px;border-radius:50%;display:grid;place-items:center;font-weight:600;background:var(--soft);color:var(--cobre)}
.sl{font-size:.88rem;font-weight:600;border-radius:99px;padding:.3rem .8rem;background:var(--soft);color:var(--cobre);white-space:nowrap}.sl.ok{background:#dcefe4;color:var(--ok)}.sl.p{background:var(--pri);color:var(--onpri)}
.ses{display:flex;gap:5px;margin:.6rem 0 .4rem}.ses i{flex:1;height:9px;border-radius:9px;background:#f0e0d9}.ses i.u{background:var(--acc)}
.ln{display:grid;grid-template-columns:1fr 1.1fr;gap:clamp(28px,7vw,100px);align-items:center;margin-bottom:clamp(56px,8vw,110px)}.ln:last-child{margin:0}.ln:nth-child(odd) .q{order:-1}.ln h3{font-size:clamp(1.5rem,2.6vw,2.05rem);font-weight:500;letter-spacing:-.02em;margin-bottom:.8rem;line-height:1.15}.ln p{color:var(--mut);max-width:46ch}
.q{border-radius:44px;padding:clamp(22px,5vw,60px);position:relative;overflow:hidden;background:linear-gradient(150deg,#f9dfd4,#e9b9a5)}.q.b{background:linear-gradient(200deg,#f6e6e3,#dfbdb8)}.q.c{background:linear-gradient(150deg,#e7ddd9,#cfbab2)}.q .pq{position:absolute;width:85%;right:-28%;bottom:-20%;opacity:.55}.q .v{position:relative}
.bal{background:#dcf3e2;border-radius:18px 18px 4px 18px;padding:.9rem 1.1rem;margin:.9rem 0 .9rem 8%;font-size:1rem;line-height:1.45}
.bar{display:grid;gap:.8rem;margin-top:.9rem}.bar div{font-size:.95rem;display:flex;justify-content:space-between;flex-wrap:wrap}.bar div::after{content:"";flex:0 0 100%;height:10px;border-radius:9px;margin-top:5px;background:linear-gradient(90deg,var(--c) var(--w),#f3e9e4 0)}
.tudo{background:#fff}.gr{display:grid;grid-template-columns:repeat(4,1fr);gap:2.5rem clamp(20px,3vw,44px)}.gr h3{color:var(--cobre);margin-bottom:.8rem}.gr li{padding:.42rem 0;color:var(--ink)}
.seg{background:var(--side);color:#f7e7e0;overflow:hidden;position:relative}.seg .wrap{display:grid;grid-template-columns:1fr 1.2fr;gap:clamp(30px,6vw,90px)}.seg dl{display:grid;gap:1.7rem}.seg dt{font-weight:600;font-size:1.15rem;color:#ecb7a2}.seg dd{color:#d9cbc5;margin-top:.25rem}
.sec{padding:clamp(72px,9.5vw,128px) 0}.meio{text-align:center;max-width:20ch;margin:0 auto clamp(52px,6vw,84px)}
.tres{display:grid;grid-template-columns:repeat(3,1fr);gap:clamp(30px,5vw,72px);text-align:center}.lente img{display:block;width:100%;height:100%;border-radius:50%}.lente{width:min(270px,78%);aspect-ratio:1;border-radius:50%;margin:0 auto 2.9rem;background-size:cover;box-shadow:0 0 0 12px #fff,0 0 0 13px #edd3c8,0 0 0 30px #fdf3ee;position:relative}
.l2 i{position:absolute;width:26px;height:26px;border-radius:50%;background:#fff;border:2px solid var(--cobre);font:600 12px/22px Figtree,sans-serif;color:#6d3421}.tres h3{font-size:1.55rem;font-weight:500;letter-spacing:-.02em;margin-bottom:.6rem}.tres p{color:var(--mut);max-width:32ch;margin:0 auto}
.dia{background:#fdf6f2}.dia .int{max-width:760px;margin-bottom:clamp(40px,6vw,76px)}.tudo h2{margin-bottom:clamp(36px,5vw,60px)}
.link{background:linear-gradient(100deg,#f7dccf,#eebfab)}.link .wrap{display:grid;grid-template-columns:.8fr 1.2fr;gap:clamp(36px,7vw,110px);align-items:center}.link li{padding:1.2rem 0;border-top:1px solid rgb(140 74 51/.32);font-size:1.12rem}.link li b{font-weight:600}.link p{margin-top:1rem;color:#463b3a}
.faq .wrap{max-width:820px}.faq h2{margin-bottom:1.6rem}
.fim{background:linear-gradient(#fcf1ec,#f1c9b8);text-align:center;overflow:hidden;padding-top:clamp(70px,9vw,120px)}.fim h2{font-size:clamp(2.1rem,5vw,3.8rem);max-width:16ch;margin:0 auto 1.7rem}.fim .acoes{justify-content:center;position:relative;z-index:2}.fim .flor{display:block;width:min(900px,120%);margin:10px auto -12%}
@media(max-width:860px){.ln,.seg .wrap,.tres,.link .wrap{grid-template-columns:minmax(0,1fr)}.tres{gap:60px}.ln:nth-child(odd) .q{order:0}.gr{grid-template-columns:1fr 1fr}.q{border-radius:32px}}@media(max-width:420px){.gr{grid-template-columns:1fr;gap:1.6rem}}
.topo .wrap{width:min(1300px,100% - 40px)}.hero .cp{width:min(1300px,100% - 40px);margin-inline:auto;display:grid;grid-template-columns:1fr minmax(0,540px) 1fr;min-height:min(880px,100svh);align-items:end;position:relative}
.hero h1{align-self:start;font-size:clamp(2.6rem,4.5vw,4.1rem);position:relative;z-index:3;margin-right:-70px;padding-top:clamp(130px,22vh,200px)}.lado{align-self:start;position:relative;z-index:3;padding-top:clamp(136px,23vh,208px);margin-left:-10px}.lado .s{font-size:1.13rem;color:#463b3a;margin-bottom:1.3rem}.lado .acoes{flex-direction:column;align-items:flex-start}.lado .bt.l{background:rgb(255 255 255/.6)}
.cena{position:relative}.rs{position:relative;z-index:2;display:block;height:auto;width:min(100%,calc((100svh - 130px)*.803));margin:0 auto}.cena .flor{position:absolute;z-index:1;width:215%;max-width:none;left:-57.5%;bottom:-3%}
.cp>.v{position:absolute;z-index:4;width:290px;bottom:8%}.cp>.v1{left:1%}.cp>.v3{right:1%}
@media(max-width:1080px){.hero .cp{grid-template-columns:minmax(0,1fr);min-height:0;padding-top:106px}.hero h1{margin:0;padding:0;text-align:center}.lado{order:1;margin:1rem auto 0;padding:0;text-align:center;max-width:480px}.lado .acoes{flex-direction:row;justify-content:center}.cena{order:2;margin-top:30px}.rs{width:min(88%,430px)}.cena .flor{width:170%;left:-35%}.cp>.v{width:min(320px,90%);left:50%;right:auto;translate:-50%;bottom:14px}.cp>.v1,.cp>.v .li+.li{display:none}}
@media(max-width:560px){.rs{width:min(100%,430px)}.cp>.v{bottom:8px;padding:.45rem .9rem}}
</style>
