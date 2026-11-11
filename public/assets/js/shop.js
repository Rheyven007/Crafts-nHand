import { icon, renderRating, renderProductCard, SearchDrawerResults, createShopView } from './storefront-ui.js';
import { defaults, filterCatalog, normalizeCatalog, quote } from './shop-model.js';

export function createShop({state, $, esc, money, button, select, field, addressFields, productPhoto,
  openModal, modal, api, render, navigate, saveCart, cartLines, subtotal, toast, date, badge}) {
  const read = (key, fallback) => {
    try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch { return fallback; }
  };
  const persist = (key, value) => {
    try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* Browser storage is optional. */ }
  };
  state.shop = { filters:{...defaults}, coupon:'', wishlist:[], product:null, step:0, confirmed:null };
  const shop = state.shop;
  const view = createShopView(state);
  const wishlistKey = () => 'cnh-wishlist-' + (state.user?.id || 'guest');
  const products = () => normalizeCatalog(state.catalog);
  const filtered = () => filterCatalog(products(), shop.filters);
  const isSaved = id => shop.wishlist.includes(id);
  const photo = (p, key, css) => productPhoto({...p, image:key}, css);
  const heading = (eyebrow, title, description = '') =>
    `<div class="shop-heading"><span class="eyebrow">${eyebrow}</span><h1>${title}</h1><p>${description}</p></div>`;
  const rating = p => renderRating(p.rating,p.reviewCount);
  const status = value => ['out_for_delivery','delivery_failed'].includes(value) ? 'shipped'
    : ['awaiting_confirmation','confirmed','packing','ready'].includes(value) ? 'processing' : value;
  const empty = (heading, body, action) => `<div class="shop-empty"><span aria-hidden="true">${icon('empty',false,28)}</span><h2>${heading}</h2><p>${body}</p>${action}</div>`;

  function card(p) {
    return renderProductCard({ product:p, stock:p.options.reduce((sum,v)=>sum+v.available,0),
      saved:isSaved(p.id), photo:photo(p,p.images[0],'product-image'), money });
  }

  function cards() {
    const list = filtered();
    queueMicrotask(() => { const count = $('#results-count'); if (count) count.textContent = `${list.length} ${list.length===1?'piece':'pieces'} found`; });
    return list.map(card).join('') || empty('No pieces found','Try a different search or clear the filters.',
      '<button class="btn secondary" data-action="reset-filters">Clear filters</button>');
  }

  function filters(drawer = false) {
    const list = products();
    const values = key => [...new Set(list.flatMap(p=>p.variants[key]))].sort();
    const max = Math.max(100,...list.flatMap(p=>p.variants.options.map(v=>v.price)));
    const f = shop.filters;
    const maxId = drawer ? 'drawer-max' : 'shop-max';
    const minId = drawer ? 'drawer-min' : 'shop-min';
    const swatches = (name, options) => options.length ? `<fieldset><legend>${name==='color'?'Color':'Size'}</legend><div class="shop-swatches">
      ${['',...options].map(value => `<button type="button" class="chip ${f[name]===value?'active':''}" aria-pressed="${f[name]===value}" data-shop-action="facet" data-facet="${name}" data-value="${esc(value)}">${name==='color'&&value?swatch(value):''}${esc(value||'Any')}</button>`).join('')}</div></fieldset>` : '';
    return `<div class="shop-filters">
      <fieldset><legend>Categories</legend><div class="shop-category-filters">${[...new Set(list.map(p=>p.category))].sort().map(category=>`<label class="shop-check"><input type="checkbox" name="categories" value="${esc(category)}" ${f.categories.includes(category)?'checked':''}> ${esc(category)}</label>`).join('')}</div></fieldset>
      <fieldset class="shop-range"><legend>Price range</legend>
      <output data-price-value>${money(f.min||0)} – ${money(f.max||max)}</output>
      <div class="shop-range-track" style="--range-start:${Number(f.min||0)/max*100}%;--range-end:${Number(f.max||max)/max*100}%">
        <input id="${minId}" aria-label="Minimum price" name="min" type="range" min="0" max="${max}" step="1" value="${f.min||0}">
        <input id="${maxId}" aria-label="Maximum price" name="max" type="range" min="0" max="${max}" step="1" value="${f.max||max}">
      </div></fieldset>
      ${select('rating','Customer rating',[['','Any rating'],['5','5 stars'],['4','4 stars & up'],['3','3 stars & up']],f.rating)}
      <label class="shop-check"><input name="stock" type="checkbox" ${f.stock?'checked':''}> In stock only</label>
      ${swatches('color',values('colors'))}${swatches('size',values('sizes'))}
      <button class="btn secondary" type="button" data-action="reset-filters">Clear filters</button>
    </div>`.replaceAll('f-category',drawer?'drawer-category':'f-category').replaceAll('f-rating',drawer?'drawer-rating':'f-rating');
  }

  function search(id, placeholder) {
    return `<div class="shop-search"><label class="sr-only" for="${id}">Search products</label>
      <input id="${id}" data-shop-search type="search" placeholder="${placeholder}" autocomplete="off" aria-autocomplete="list" aria-controls="${id}-suggestions" value="${esc(shop.filters.query)}">
      <div id="${id}-suggestions" class="shop-suggestions" hidden></div></div>`;
  }

  function collection() {
    return `<section id="collection" class="discover-section">
      <div class="market-heading"><div><span class="eyebrow">CURATED FOR EVERYDAY</span><h2>Find your next favorite.</h2></div>${search('search','Search the collection…')}</div>
      <div class="shop-category-pills" role="group" aria-label="Product categories">${['All pieces',...new Set(products().map(p=>p.category))].map(c=>`<button class="chip ${(c==='All pieces'?!shop.filters.categories.length:shop.filters.categories.includes(c))?'active':''}" data-shop-action="category" data-value="${esc(c)}" aria-pressed="${c==='All pieces'?!shop.filters.categories.length:shop.filters.categories.includes(c)}">${esc(c)}</button>`).join('')}</div><div class="shop-toolbar"><button class="btn secondary shop-filter-toggle" data-shop-action="filters">${icon('filters')} Filters</button><span id="results-count" aria-live="polite"></span>
      <div class="shop-sort">${select('sort','Sort by',[['featured','Featured'],['low','Price: Low to High'],['high','Price: High to Low'],['rated','Highest Rated'],['newest','Newest']],shop.filters.sort)}</div></div>
      <div id="active-filters" class="active-filters" aria-label="Active filters">${activeFilters()}</div><div class="shop-catalog"><aside aria-label="Catalog filters">${filters()}</aside><div class="products" id="product-grid">${cards()}</div></div></section>`;
  }

  function swatch(color) {
    const colors={black:'#1e293b',white:'#fff',natural:'#ddcdb1',sand:'#d4ba91',sage:'#8d9a7e',terracotta:'#b95f48',
      ochre:'#c68b3a',peach:'#f2ad91',sky:'#8fbdd9',forest:'#36664d',red:'#c43d4e',blue:'#3b72b5',green:'#508260',
      pink:'#da83a4',purple:'#8256a4',yellow:'#e5b847',gray:'#94a3b8',grey:'#94a3b8',brown:'#8c614c'};
    const colorKey=color.toLowerCase();
    return `<span class="shop-swatch" aria-hidden="true" style="--swatch:${Object.hasOwn(colors,colorKey)?colors[colorKey]:'#e2e8f0'}"></span>`;
  }

  function drawer(title, html, type) {
    openModal(title, html, type);
  }

  function totals(shipping = 'standard', final = false) {
    const q = quote(subtotal(final ? undefined : state.cart),state.config,shipping,shop.coupon);
    return `<div class="totals"><div><span>Subtotal</span><span>${money(q.subtotal)}</span></div>
      ${q.discount ? `<div><span>Discount</span><span>−${money(q.discount)}</span></div>` : ''}
      <div><span>${final?'Shipping':'Estimated shipping'}</span><span>${state.config.delivery_ready?money(q.fee):'Pending'}</span></div>
      <div><span>${final?'Tax':'Estimated tax'}</span><span>${money(q.tax)}</span></div>
      <div class="total"><span>${final?'Total due':'Estimated total'}</span><span>${money(q.total)}</span></div></div>`;
  }
  function quantity(value, min, max, attrs, label) {
    return `<div class="shop-quantity">
      <button type="button" data-shop-action="quantity" data-delta="-1" aria-label="Decrease ${esc(label)}" ${value<=min?'disabled':''}>${icon('minus',false,16)}</button>
      <input type="number" min="${min}" max="${max}" value="${value}" ${attrs} required aria-label="${esc(label)}">
      <button type="button" data-shop-action="quantity" data-delta="1" aria-label="Increase ${esc(label)}" ${value>=max?'disabled':''}>${icon('plus',false,16)}</button></div>`;
  }
  function cartBody() {
    const lines = cartLines(state.cart);
    if (!lines.length) return empty('Your bag is empty','Give something handmade a home.',
      '<button class="btn" data-shop-action="browse">Explore the collection</button>');
    const total=subtotal(state.cart), target=Number(state.config.free_shipping_threshold)||0;
    const remaining=Math.max(0,target-total);
    const progress=target&&state.config.delivery_ready?`<div class="shop-shipping-progress">
      <p>${icon('truck')} ${remaining?`Add <strong>${money(remaining)}</strong> for free standard shipping.`:'You qualify for free standard shipping.'}</p>
      <progress max="${target}" value="${Math.min(total,target)}" aria-label="Free standard shipping progress"></progress></div>`:'';
    return `${progress}<div class="shop-bag">${lines.map(({variant:v,variant_id:id,quantity:n})=>`<article class="cart-row">
      ${v?photo(v,v.image,'cart-photo'):''}<div><strong>${esc(v?.name||'Unavailable item')}</strong><p>${esc(v?[v.color,v.size].filter(Boolean).join(' / ')||v.variant:'')} ${v?'· '+money(v.price):''}</p>
      ${v?quantity(Number(n),1,Math.max(Number(n),Math.min(99,Number(v.available))),`data-shop-cart="${id}"`,'Quantity for '+v.name):''}
      ${v&&Number(n)>Number(v.available)?'<small>Quantity exceeds available stock.</small>':''}</div>
      <button class="navlink shop-trash" data-shop-action="remove" data-id="${id}" aria-label="Remove ${esc(v?.name||'item')}">${icon('trash')}</button></article>`).join('')}</div>
      <form data-shop-form="coupon" class="shop-coupon">${field('coupon','Coupon code',shop.coupon,'text','maxlength="80"')}<button class="btn secondary" type="submit">Apply</button><p role="status">${shop.coupon?'Coupon applied.':state.config.demo?'Try HANDMADE10 in this demo.':''}</p></form>
      ${totals()}<button class="btn shop-full" data-action="checkout" ${lines.some(i=>!i.variant||Number(i.quantity)>Number(i.variant.available))?'disabled':''}>Proceed to checkout ${icon('right')}</button>`;
  }
  const showCart = () => drawer('Shopping bag',cartBody(),'cart');
  const showWishlist = () => drawer('Saved pieces', products().filter(p=>isSaved(p.id)).map(card).join('')
    || empty('Your wishlist is empty','Save your favorites using the heart on any product.',
      '<button class="btn" data-shop-action="browse">Explore the collection</button>'),'wishlist');

  function syncQuantity(input) {
    const wrap = input.closest('.shop-quantity');
    if (!wrap) return;
    wrap.firstElementChild.disabled = Number(input.value) <= Number(input.min);
    wrap.lastElementChild.disabled = Number(input.value) >= Number(input.max);
  }
  async function updateCart(items, reopen = true) {
    await saveCart(items);
    view.publish();
    if(state.tab==='checkout'){
      const form=$('form[data-form="checkout"]');
      if(!form){render();if(reopen)showCart();return;}
      $('#shop-totals').innerHTML=totals(shippingValue(form),true);
      $('#shop-checkout-items').innerHTML=checkoutItems();
      if(!state.buyNow) $('[type="submit"]',form).disabled=!state.cart.length||cartLines().some(i=>!i.variant||Number(i.quantity)>Number(i.variant.available));
      document.querySelectorAll('.shop-count').forEach(b=>b.textContent=state.cart.reduce((n,i)=>n+Number(i.quantity),0));
    } else {
      render();
      if(state.tab==='product')loadReviews(shop.product.id);
    }
    if (reopen) showCart();
  }

  function reviewMarkup(data) {
    const total = data.counts.reduce((n,r)=>n+Number(r.count),0);
    const average = total ? data.counts.reduce((n,r)=>n+Number(r.count)*Number(r.rating),0)/total : 0;
    return `<div class="shop-review-summary"><div><strong>${total?average.toFixed(1):'—'}</strong><p>${total} ${total===1?'review':'reviews'}</p></div><div>
      ${[5,4,3,2,1].map(n=>{const count=Number(data.counts.find(r=>Number(r.rating)===n)?.count)||0;return `<div class="shop-review-bar"><span>${n} ${icon('star',true,12)}</span><meter min="0" max="${total||1}" value="${count}" aria-label="${n} star reviews"></meter><span>${count}</span></div>`;}).join('')}</div></div>
      ${data.reviews.map(r=>`<article class="shop-review"><strong>${esc(r.author)} · ${Number(r.rating)} / 5 ${icon('star',true,13)}</strong><small>Verified purchase · ${date(r.created_at)}</small><p>${esc(r.body)}</p></article>`).join('')||'<p>There are no customer reviews yet.</p>'}
      ${data.eligible?`<form data-shop-form="review">${select('rating','Your rating',[5,4,3,2,1],data.mine?.rating||5)}<label for="shop-review-body">Your review</label><textarea required maxlength="1000" name="body" id="shop-review-body">${esc(data.mine?.body)}</textarea><button type="submit" class="btn">${data.mine?'Update':'Post'} review</button></form>`:''}`;
  }
  async function loadReviews(id, data) {
    const target = $('#shop-reviews');
    try {
      const result = data || await api(`/catalog/${id}/reviews`);
      if (target?.isConnected) target.innerHTML = reviewMarkup(result);
    } catch (error) { if (target?.isConnected) target.textContent = error.message; }
  }
  function product(id) {
    const p = products().find(p=>p.id===id);
    if (!p) return;
    shop.product = p;
    shop.variant = p.options.find(v=>v.available>0) || p.options[0];
    shop.image = 0;
    if (modal.open) modal.close();
    modal.classList.remove('shop-drawer');
    state.tab='product'; render();
    window.scrollTo(0,0);
    loadReviews(id);
  }
  function variantOptions() {
    const p = shop.product, v = shop.variant;
    const group = (key, options) => options.length ? `<fieldset><legend>${key==='color'?'Color':'Size'}</legend><div class="shop-swatches">${options.map(value=>{
      const match=p.options.some(option=>option[key]===value&&option.available>0&&(key==='color'||option.color===v.color));
      return `<button type="button" class="chip ${v[key]===value?'active':''}" data-shop-action="variant" data-facet="${key}" data-value="${esc(value)}" aria-pressed="${v[key]===value}" ${match?'':'disabled'}>${key==='color'?swatch(value):''}${esc(value)}${match?'':' · Sold out'}</button>`;
    }).join('')}</div></fieldset>` : '';
    const similar = p.options.filter(option => option.color===v.color && option.size===v.size);
    return group('color',p.variants.colors) + group('size',p.variants.sizes)
      + (similar.length>1 ? select('variant_id','Option',similar.map(o=>[o.variant_id,o.variant]),v.variant_id) : `<input type="hidden" name="variant_id" value="${v.variant_id}">`);
  }
  function purchase() {
    const v = shop.variant;
    return `<p class="shop-price"><strong>${money(v.price)}</strong> ${v.originalPrice>v.price?`<del>${money(v.originalPrice)}</del>`:''}</p>
      ${variantOptions()}<p id="variant-stock" class="shop-stock ${v.available>3?'in-stock':v.available?'low-stock':'out-stock'}">${v.available>3?'In stock':v.available?`Low stock · ${v.available} left`:'Sold out'}</p>
      ${quantity(1,1,Math.max(1,Math.min(v.available,99)),'name="quantity"','Quantity')}
      <p class="form-error" role="alert"></p><div class="purchase-actions"><button class="btn" type="submit" ${v.available>0?'':'disabled'}>${icon('cart')} Add to cart</button><button class="btn secondary" type="submit" data-buy-now ${v.available>0&&state.config.delivery_ready?'':'disabled'}>Buy now ${icon('right')}</button></div>`;
  }
  function gallery() {
    const p = shop.product;
    return `<div class="shop-zoom">${photo(p,p.images[shop.image],'detail-image')}</div>
      ${p.images.length>1?`<div class="shop-thumbs">${p.images.map((key,index)=>`<button type="button" data-shop-action="image" data-id="${index}" aria-label="Photo ${index+1}" aria-pressed="${shop.image===index}">${photo(p,key,'shop-thumb')}</button>`).join('')}</div>`:''}`;
  }
  function productPage() {
    const p = shop.product;
    if (!p) return '';
    const related=products().filter(other=>other.id!==p.id).sort((a,b)=>Number(b.category===p.category)-Number(a.category===p.category)).slice(0,4);
    return `<div class="shop-page"><button class="navlink" data-shop-action="browse">${icon('left')} Back to collection</button>
      <div class="shop-pdp"><div id="shop-gallery">${gallery()}</div><div>
      ${heading(esc(p.category),esc(p.title),esc(p.description))}<p id="shop-pdp-rating" class="shop-rating">${rating(p)}</p>
      <button class="btn secondary small" data-shop-action="wish" data-id="${p.id}" aria-pressed="${isSaved(p.id)}">${icon('heart',isSaved(p.id))} ${isSaved(p.id)?'Saved':'Save to wishlist'}</button>
      <form data-form="add-cart" id="shop-purchase">${purchase()}</form>
      <details open><summary>Product details ${icon('down')}</summary><p>${esc(p.description)}</p><p>${esc(p.category)} · ${esc(p.tags.join(', ')||p.title)}</p></details>
      <details><summary>Materials &amp; care ${icon('down')}</summary><p>${esc(p.materials_care||'Contact the shop for material and care instructions.')}</p></details>
      <details><summary>Shipping &amp; returns ${icon('down')}</summary><p>${state.config.delivery_ready?`Standard delivery in ${esc(state.config.zone)} · ${money(state.config.fee)}`:'Shipping details are pending.'}</p><p>Request a return from your account within ${Number(state.config.return_days)||7} days of delivery.</p></details></div></div>
      <section class="shop-section"><h2>Customer reviews</h2><div id="shop-reviews" aria-live="polite"><div class="shop-skeleton" aria-label="Loading reviews"></div></div></section>
      ${related.length?`<section class="shop-section"><h2>You might also like</h2><div class="products">${related.map(card).join('')}</div></section>`:''}</div>`;
  }

  const checkoutItems = () => cartLines().map(({variant:v,quantity})=>v?
    `<div class="shop-checkout-items-row">${photo(v,v.image,'shop-result-photo')}<span><strong>${esc(v.name)}</strong>
    <small>${esc([v.color,v.size].filter(Boolean).join(' / ')||v.variant)} · Qty ${Number(quantity)}</small></span><strong>${money(v.price*quantity)}</strong></div>`:
    '<p>Unavailable item</p>').join('');
  function checkoutPage() {
    if (!cartLines().length) return empty('Your bag is empty','Add a piece to start checkout.',button('Back to collection','store'));
    if (cartLines().some(i=>!i.variant||Number(i.quantity)>Number(i.variant.available))) return empty('Check your shopping bag','Some quantities exceed available stock.', '<button class="btn" data-shop-action="cart">Open shopping bag</button>');
    if (!state.config.delivery_ready) return empty('Checkout is paused','The store is configuring delivery.',button('Back to collection','store'));
    const shipping = () => `<label class="shop-choice"><input type="radio" name="shipping_method" value="standard" checked><span><strong>Standard</strong><small>Estimated 3–5 days</small></span><b>${money(quote(subtotal(),state.config).fee)}</b></label>
      <label class="shop-choice"><input type="radio" name="shipping_method" value="express" ${state.config.express_fee===false||state.config.express_fee==null?'disabled':''}><span><strong>Express</strong><small>${state.config.express_fee===false||state.config.express_fee==null?'Currently unavailable':'Estimated 1–2 days'}</small></span><b>${state.config.express_fee===false||state.config.express_fee==null?'—':money(state.config.express_fee)}</b></label>`;
    shop.step = 0;
    return `<div class="shop-page">${heading('SECURE CHECKOUT','Checkout','Review your details before placing your order.')}
      <div class="shop-checkout"><form class="panel" data-form="checkout">
      <ol class="shop-steps">${['Address','Delivery','Payment','Review'].map((step,i)=>`<li ${i===0?'aria-current="step"':''}>${i+1}. ${step}</li>`).join('')}</ol>
      <fieldset data-step="0"><legend>Shipping address & contact</legend><div id="saved-addresses"></div>
      ${field('email','Email address',state.user?.email,'email','required maxlength="190" autocomplete="email"')}${addressFields()}</fieldset>
      <fieldset data-step="1" hidden disabled><legend>Shipping method</legend>${shipping()}</fieldset>
      <fieldset data-step="2" hidden disabled><legend>Payment method</legend>
      <label class="shop-choice"><input type="radio" name="payment" value="cod" checked> ${icon('cash')} Cash on Delivery</label>
      ${state.config.demo?`<p>Preview online payment with sample data.</p>${['Credit card','Apple Pay','PayPal'].map(x=>`<label class="shop-choice"><input type="radio" name="payment" value="${x}"> ${icon(x==='Credit card'?'lock':'shield')} ${x} · simulation</label>`).join('')}<div id="shop-mock"></div>`:''}</fieldset>
      <fieldset data-step="3" hidden disabled><legend>Review your order</legend><div id="shop-review-order"></div></fieldset>
      <p class="form-error" role="alert"></p><div class="purchase-actions"><button class="btn secondary" type="button" data-shop-action="prev" hidden>Back</button><button class="btn" type="button" data-shop-action="next">Continue ${icon('right')}</button>
      <button class="btn" type="submit" hidden>Place order</button></div></form>
      <aside class="panel shop-order-summary"><h2>Order summary</h2>
      <div id="shop-checkout-items">${checkoutItems()}</div><div id="shop-totals">${totals('standard',true)}</div></aside></div></div>`;
  }
  const shippingValue = f => $('input[name="shipping_method"]:checked',f)?.value || 'standard';
  const paymentValue = f => $('input[name="payment"]:checked',f)?.value || 'cod';
  function step(delta) {
    const f = $('form[data-form="checkout"]');
    const current = shop.step;
    if (delta>0 && [...f.querySelectorAll(`[data-step="${current}"] input,[data-step="${current}"] select,[data-step="${current}"] textarea`)].some(input=>!input.reportValidity())) return;
    shop.step = Math.max(0,Math.min(3,current+delta));
    const summary = $('#shop-review-order');
    if (shop.step===3) summary.innerHTML = `<p><strong>${esc(f.elements.recipient.value)}</strong><br>${esc(f.elements.street.value)}, ${esc(f.elements.barangay.value)}, ${esc(f.elements.city.value)}<br>${esc(f.elements.email.value)} · ${esc(f.elements.phone.value)}</p>
      <p>${shippingValue(f)==='express'?'Express':'Standard'} delivery · ${esc(paymentValue(f)==='cod'?'Cash on Delivery':paymentValue(f)+' simulation')}</p>`;
    f.querySelectorAll('[data-step]').forEach(panel=>{ panel.hidden=Number(panel.dataset.step)!==shop.step; panel.disabled=Number(panel.dataset.step)>shop.step; });
    f.querySelectorAll('.shop-steps li').forEach((li,i)=> i===shop.step ? li.setAttribute('aria-current','step') : li.removeAttribute('aria-current'));
    $('[data-shop-action="prev"]',f).hidden=shop.step===0;
    $('[data-shop-action="next"]',f).hidden=shop.step===3;
    $('[type="submit"]',f).hidden=shop.step!==3;
    $('[type="submit"]',f).textContent=paymentValue(f)==='cod'?'Place Cash on Delivery order':'Complete simulated payment';
    $('.form-error',f).textContent='';
    const legend=$(`[data-step="${shop.step}"] legend`,f);
    legend.tabIndex=-1;
    legend.focus();
  }

  function deliveryEstimate(order) {
    const start=new Date(order.created_at.replace(' ','T').replace(/Z?$/,'Z'));
    const format=new Intl.DateTimeFormat('en-PH',{month:'short',day:'numeric',timeZone:'Asia/Manila'});
    const offsets=order.shipping_method==='express'?[1,2]:[3,5];
    return offsets.map(days=>format.format(new Date(start.getTime()+days*86400000))).join(' – ');
  }
  function confirmation() {
    const o=shop.confirmed;
    const range=o?deliveryEstimate(o):'';
    return `<div class="shop-page">${heading('ORDER CONFIRMATION',o?'Your order is in.':'Payment simulation complete.',
      o?`Reference ${esc(o.reference)}`:'Your sample payment completed. Your bag is available for Cash on Delivery checkout.')}
      <section class="panel shop-confirm">${o?`<h2>${icon('check')} Tracking summary</h2><p>${badge(status(o.status))} · ${o.shipping_method==='express'?'Express':'Standard'} delivery</p><p>${icon('truck')} Estimated delivery <strong>${range}</strong></p><p>The courier will confirm your delivery details.</p>
      <div class="totals"><div><span>Subtotal</span><span>${money(o.subtotal)}</span></div><div><span>Shipping</span><span>${money(o.fee)}</span></div>${Number(o.discount)?`<div><span>Discount</span><span>−${money(o.discount)}</span></div>`:''}<div><span>Tax</span><span>${money(o.tax||0)}</span></div><div class="total"><span>Total due</span><span>${money(o.total)}</span></div></div>
      ${button('Track order','order',`data-id="${o.id}"`)} <button class="btn secondary" data-shop-action="receipt">Order receipt preview</button>`:''}
      <button class="btn secondary" data-shop-action="browse">Continue shopping</button></section></div>`;
  }
  async function receipt(o) {
    const order = o.items ? o : await api('/orders/'+o.id);
    const body = `<article class="shop-receipt"><p>Crafts N Hand · ${esc(order.reference)}</p><p>${date(order.created_at)} · ${esc(order.cash_status==='due'?'Cash on Delivery due':order.cash_status)}</p>
      <ul>${order.items.map(i=>`<li>${esc(i.name)} × ${i.quantity} · ${money(i.price*i.quantity)}</li>`).join('')}</ul>
      <p>Subtotal ${money(order.subtotal)} · Shipping ${money(order.fee)} · Discount ${money(order.discount||0)} · Tax ${money(order.tax||0)}</p><strong>Total ${money(order.total)}</strong></article>`;
    const url=URL.createObjectURL(new Blob([`<!doctype html><meta charset="utf-8"><title>${esc(order.reference)} receipt</title>${body}`],{type:'text/html'}));
    openModal('Order receipt preview',body+`<a class="btn" href="${url}" download="${esc(order.reference)}-receipt.html">Download receipt</a>`);
    modal.addEventListener('close',()=>URL.revokeObjectURL(url),{once:true});
  }

  function activeFilters() {
    const f=shop.filters, chips=[];
    for(const category of f.categories) chips.push(['categories',category,category]);
    if(f.query) chips.push(['query','',`Search: ${f.query}`]);
    if(f.min) chips.push(['min','',`From ${money(f.min)}`]);
    if(f.max) chips.push(['max','',`Up to ${money(f.max)}`]);
    if(f.rating) chips.push(['rating','',`${f.rating} stars & up`]);
    if(f.stock) chips.push(['stock','','In stock']);
    for(const key of ['color','size']) if(f[key]) chips.push([key,'',`${key==='color'?'Color':'Size'}: ${f[key]}`]);
    return chips.map(([key,value,label])=>`<button type="button" class="active-filter" data-shop-action="remove-filter" data-filter-key="${esc(key)}" data-value="${esc(value)}" aria-label="Remove filter ${esc(label)}">${esc(label)} ${icon('x',false,14)}</button>`).join('');
  }
  const updateResults = () => { const grid=$('#product-grid'); if(grid)grid.innerHTML=cards(); const active=$('#active-filters'); if(active)active.innerHTML=activeFilters(); };
  function syncCategories() {
    state.category=shop.filters.category;
    document.querySelectorAll('[data-shop-action=category]').forEach(button=>{
      const active=button.dataset.value==='All pieces' ? !shop.filters.categories.length : shop.filters.categories.includes(button.dataset.value);
      button.classList.toggle('active',active);
      button.setAttribute('aria-pressed',String(active));
    });
    document.querySelectorAll('.shop-filters [name=categories]').forEach(input=>input.checked=shop.filters.categories.includes(input.value));
  }
  function showSearch(value) {
    drawer('Search the collection',`${search('drawer-search','Search by product, category or material…')}<div id="shop-live-results" aria-live="polite"></div>`,'search');
    const input=$('#drawer-search');
    input.value=value;
    updateSearchDrawer(value);
    input.focus();
    input.setSelectionRange(input.value.length,input.value.length);
  }
  function updateSearchDrawer(value) {
    const target=$('#shop-live-results');
    if (!target) return;
    const results=filterCatalog(products(),{...defaults,query:value}).slice(0,12);
    target.innerHTML=results.length?SearchDrawerResults({results,photo:p=>photo(p,p.images[0],'shop-result-photo'),money}):
      '<p class="notice">No matching pieces. Try a different search.</p>';
  }
  let timer;
  function applyQuery(value) {
    shop.filters.query=value;
    document.querySelectorAll('[data-shop-search]').forEach(input=>{ if (input.value!==value) input.value=value; });
    updateResults();
  }
  async function searchGo(value) {
    clearTimeout(timer);
    applyQuery(value);
    if(state.tab!=='store')await navigate('store');
    document.querySelectorAll('.shop-suggestions').forEach(box=>box.hidden=true);
    $('#collection')?.scrollIntoView();
  }
  async function browse() {
    if (modal.open) modal.close();
    await navigate('store');
    $('#collection')?.scrollIntoView();
  }
  document.addEventListener('input',e=>{
    const input=e.target;
    if(input.matches('[data-shop-search]')){
      clearTimeout(timer);
      timer=setTimeout(()=>{
        if (!input.isConnected) return;
        applyQuery(input.value);
        if(input.id==='drawer-search'){updateSearchDrawer(input.value);return;}
        const box=$('#'+input.id+'-suggestions');
        const matches=input.value.trim()?filtered().slice(0,5):[];
        box.innerHTML=matches.map(p=>`<button type="button" data-action="product" data-id="${p.id}">${esc(p.title)} <small>${esc(p.category)}</small></button>`).join('');
        box.hidden=!matches.length || document.activeElement!==input;
      },160);
    }
    if(input.matches('.shop-range input')){
      const maximum=Number(input.max), name=input.name;
      const floor=Number(shop.filters.min||0), ceiling=Number(shop.filters.max||maximum);
      const value=Number(input.value);
      shop.filters[name]=String(name==='min'?Math.min(value,ceiling):Math.max(value,floor));
      document.querySelectorAll('.shop-range').forEach(range=>{
        const min=Number(shop.filters.min||0), max=Number(shop.filters.max||maximum);
        $('[name=min]',range).value=min;
        $('[name=max]',range).value=max;
        $('[data-price-value]',range).textContent=`${money(min)} – ${money(max)}`;
        const track=$('.shop-range-track',range);
        track.style.setProperty('--range-start',min/maximum*100+'%');
        track.style.setProperty('--range-end',max/maximum*100+'%');
      });
      updateResults();
    }
    if(input.closest('.shop-quantity'))syncQuantity(input);
  });
  document.addEventListener('keydown',e=>{
    if(e.target.matches('[data-shop-search]')){
      if(e.key==='Enter'){e.preventDefault();if(modal.dataset.shopDrawer==='search')modal.close();searchGo(e.target.value).catch(error=>toast(error.message));}
      if(e.key==='Escape')$('#'+e.target.id+'-suggestions').hidden=true;
      if(e.key==='ArrowDown'){e.preventDefault();$('#'+e.target.id+'-suggestions button')?.focus();}
    }
  });
  document.addEventListener('focusin',e=>{
    document.querySelectorAll('.shop-search').forEach(wrap=>{if(!wrap.contains(e.target))$('.shop-suggestions',wrap).hidden=true;});
  });
  document.addEventListener('change',async e=>{
    const input=e.target;
    try {
      if(input.closest('.shop-filters') && input.name==='categories'){
        shop.filters.categories=input.checked?[...new Set([...shop.filters.categories,input.value])]:shop.filters.categories.filter(category=>category!==input.value);
        shop.filters.category='All pieces'; syncCategories(); updateResults();
      }
      if(input.closest('.shop-filters')&&['rating','stock'].includes(input.name)){
        shop.filters[input.name]=input.type==='checkbox'?input.checked:input.value;
        document.querySelectorAll(`.shop-filters [name=${input.name}]`).forEach(field=>{if(field.type==='checkbox')field.checked=input.checked;else field.value=input.value;});
        syncCategories(); updateResults();
      }
      if(input.closest('.shop-sort')){shop.filters.sort=input.value;updateResults();}
      if(input.dataset.shopCart){
        const id=Number(input.dataset.shopCart), qty=Number(input.value);
        if(!input.checkValidity()){input.reportValidity();return;}
        await updateCart(state.cart.map(i=>Number(i.variant_id)===id?{...i,quantity:qty}:i),modal.open);
      }
      if(input.name==='variant_id'&&input.closest('#shop-purchase')){
        shop.variant=shop.product.options.find(v=>v.variant_id===Number(input.value));
        $('#shop-purchase').innerHTML=purchase();
      }
      if(input.name==='shipping_method')$('#shop-totals').innerHTML=totals(shippingValue(input.form),true);
      if(input.name==='payment'&&$('#shop-mock')){
        $('#shop-mock').innerHTML=input.value==='Credit card'?'<div class="notice"><strong>Sample card</strong><label>Card number<input value="4242 4242 4242 4242" readonly></label><label>Expiry<input value="12 / 30" readonly></label><label>Security code<input value="123" readonly></label></div>':input.value==='cod'?'':`<p class="notice">${esc(input.value)} sample wallet is ready.</p>`;
      }
    } catch(error){toast(error.message);if(input.dataset.shopCart&&modal.open)showCart();}
  });

  document.addEventListener('submit',async e=>{
    const form=e.target;
    const type=form.dataset.shopForm;
    if(!type)return;
    e.preventDefault();
    const submit=$('[type=submit]',form);
    if(submit.disabled)return;
    submit.disabled=true;
    const data=Object.fromEntries(new FormData(form));
    try {
      if(type==='coupon'){
        const code=data.coupon.trim().toUpperCase();
        if(code&&(code!==state.config.coupon_code||!state.config.coupon_percent)){$('[role=status]',form).textContent='This coupon is unavailable.';return;}
        shop.coupon=code;
        const form=$('form[data-form=checkout]');
        if(form)$('#shop-totals').innerHTML=totals(shippingValue(form),true);
        showCart();
        $('[name=coupon]',modal)?.focus();
      }
      if(type==='review'){
        const id=shop.product.id;
        const result=await api(`/catalog/${id}/reviews`,data);
        const total=result.counts.reduce((sum,row)=>sum+Number(row.count),0);
        const average=result.counts.reduce((sum,row)=>sum+Number(row.count)*Number(row.rating),0)/total;
        state.catalog=state.catalog.map(row=>Number(row.id)===id?{...row,rating:average,review_count:total}:row);
        if(state.tab!=='product'||shop.product.id!==id)return;
        Object.assign(shop.product,{rating:average,reviewCount:total});
        $('#shop-pdp-rating').innerHTML=rating(shop.product);
        loadReviews(shop.product.id,result);
        toast('Review saved.');
      }
    }catch(error){toast(error.message);}finally{submit.disabled=false;}
  });

  document.addEventListener('click',async e=>{
    const b=e.target.closest('[data-shop-action],[data-action="quick-add"],[data-action="reset-filters"],[data-discover-category]');
    if(!b)return;
    const action=b.dataset.shopAction||b.dataset.action;
    const id=Number(b.dataset.id);
    try {
      if(b.dataset.discoverCategory){shop.filters.category='All pieces';shop.filters.categories=[b.dataset.discoverCategory];syncCategories();render();$('#collection')?.scrollIntoView();}
      if(action==='reset-filters'){shop.filters={...defaults};syncCategories();if(modal.open)modal.close();render();$('#collection')?.scrollIntoView();}
      if(action==='filters')drawer('Filter the collection',filters(true),'filters');
      if(action==='remove-filter'){
        const key=b.dataset.filterKey;
        if(key==='categories')shop.filters.categories=shop.filters.categories.filter(value=>value!==b.dataset.value);
        else shop.filters[key]=key==='stock'?false:'';
        syncCategories();
        document.querySelectorAll('[data-shop-search]').forEach(input=>{input.value=shop.filters.query;});
        document.querySelectorAll('.shop-filters').forEach(container=>{container.outerHTML=filters(container.closest('.shop-drawer')!==null);});
        updateResults();
        $('#active-filters button')?.focus();
      }
      if(action==='facet'){
        const key=b.dataset.facet;
        shop.filters[key]=b.dataset.value;
        document.querySelectorAll(`[data-facet="${key}"][data-shop-action="facet"]`).forEach(chip=>{
          const active=chip.dataset.value===shop.filters[key];chip.classList.toggle('active',active);chip.setAttribute('aria-pressed',String(active));
        });
        updateResults();
      }
      if(action==='search')showSearch($('#global-search')?.value||'');
      if(action==='category'){shop.filters.category='All pieces';shop.filters.categories=b.dataset.value==='All pieces'?[]:(shop.filters.categories.includes(b.dataset.value)?shop.filters.categories.filter(category=>category!==b.dataset.value):[...shop.filters.categories,b.dataset.value]);syncCategories();updateResults();}
      if(action==='preferences')drawer('Language and currency',
        `${select('store_language','Store language',[['en-PH','English (Philippines)']],'en-PH')}${select('store_currency','Currency',[['PHP','PHP · Philippine peso']],'PHP')}<p class="form-help">Available for deliveries in the Philippines.</p>`,'preferences');
      if(action==='cart')showCart();
      if(action==='wishlist')showWishlist();
      if(action==='wish'){
        shop.wishlist=isSaved(id)?shop.wishlist.filter(x=>x!==id):[...shop.wishlist,id];
        persist(wishlistKey(),shop.wishlist);
        view.publish();
        document.querySelectorAll('.shop-wishlist-count').forEach(x=>x.textContent=shop.wishlist.length);
        document.querySelectorAll(`[data-shop-action="wish"][data-id="${id}"]`).forEach(heart=>{
          heart.setAttribute('aria-pressed',String(isSaved(id)));
          heart.innerHTML=icon('heart',isSaved(id))+(heart.classList.contains('shop-heart')?'':isSaved(id)?' Saved':' Save to wishlist');
        });
        if(modal.dataset.shopDrawer==='wishlist'&&modal.open)showWishlist();
      }
      if(action==='quick-add'){
        const p=products().find(p=>p.id===id);
        if(!p)return;
        if(p.options.length!==1){product(id);return;}
        await addItem(p.options[0],1);
      }
      if(action==='remove')await updateCart(state.cart.filter(i=>Number(i.variant_id)!==id),modal.open);
      if(action==='browse')await browse();
      if(action==='image'){shop.image=id;$('#shop-gallery').innerHTML=gallery();$(`[data-shop-action="image"][data-id="${id}"]`)?.focus();}
      if(action==='variant'){
        const key=b.dataset.facet, value=b.dataset.value, current=shop.variant;
        const matches=shop.product.options.filter(v=>v.available>0&&v[key]===value&&(key==='color'||v.color===current.color));
        if(matches.length)shop.variant=matches.find(v=>v.size===current.size)||matches[0];
        $('#shop-purchase').innerHTML=purchase();
        [...document.querySelectorAll('#shop-purchase [data-shop-action="variant"]')].find(x=>x.dataset.facet===key&&x.dataset.value===value)?.focus();
      }
      if(action==='quantity'){
        const input=$('input',b.parentElement);
        input.value=Math.max(Number(input.min),Math.min(Number(input.max),Number(input.value)+Number(b.dataset.delta)));
        syncQuantity(input);
        if(input.dataset.shopCart)input.dispatchEvent(new Event('change',{bubbles:true}));
      }
      if(action==='next'||action==='prev')step(action==='next'?1:-1);
      if(action==='receipt')await receipt(state.tab==='detail'?state.detail:shop.confirmed);
      if(action==='reorder'){
        const order=state.orders.find(o=>Number(o.id)===id)||state.detail;
        const items=state.cart.map(i=>({...i}));
        let omitted=0, added=0;
        for(const line of order.items||[]){
          const v=state.catalog.find(v=>Number(v.variant_id)===Number(line.variant_id));
          const prior=items.find(i=>Number(i.variant_id)===Number(line.variant_id));
          const qty=Math.max(0,Math.min(Number(line.quantity),Math.min(99,Number(v?.available)||0)-Number(prior?.quantity||0)));
          omitted+=Number(line.quantity)-qty;
          if(!qty||(!prior&&items.length>=50)){omitted+=qty;continue;}
          added+=qty;
          if(prior)prior.quantity=Number(prior.quantity)+qty;
          else items.push({variant_id:Number(line.variant_id),quantity:qty});
        }
        if(added)await updateCart(items);
        if(omitted)toast(`${omitted} ${omitted===1?'unit could':'units could'} not be added with current stock or bag limits.`);
      }
    }catch(error){toast(error.message);}
  });

  async function addItem(v, quantity) {
    if (!v||!Number.isInteger(quantity)||quantity<1) throw Error('Enter a valid quantity.');
    const id=Number(v.variant_id);
    const existing=state.cart.find(i=>Number(i.variant_id)===id);
    const total=Number(existing?.quantity||0)+quantity;
    if(total>Math.min(99,Number(v.available)))throw Error('This option does not have enough available stock.');
    const items=existing ? state.cart.map(i=>i===existing?{...i,quantity:total}:i) : [...state.cart,{variant_id:id,quantity:total}];
    await updateCart(items);
  }
  modal.addEventListener('close',()=>{
    if(modal.open)return;
    delete modal.dataset.shopDrawer;
    modal.classList.remove('shop-drawer');
  });
  const hydrate = () => {
    const saved=read(wishlistKey(),[]);
    shop.wishlist=Array.isArray(saved)?saved.filter(Number.isInteger):[];
    shop.coupon='';
    shop.confirmed=null;
  };
  function header() {
    return `<div class="header-search">${search('global-search','Search handmade finds')}<button type="button" data-shop-action="search" aria-label="Open search results">${icon('search')}</button></div>`;
  }
  function orderCards(orders) {
    return orders.map(o=>`<article class="panel shop-history"><div><h3>${esc(o.reference)}</h3><p>${date(o.created_at)}</p></div>
      <div>${badge(status(o.status))}<p><strong>${money(o.total)}</strong></p></div>
      <ul>${(o.items||[]).map(i=>`<li>${esc(i.name)} × ${Number(i.quantity)}</li>`).join('')}</ul>
      <div>${button('View order ↗','order',`data-id="${o.id}"`,'small secondary')} <button class="btn small" data-shop-action="reorder" data-id="${o.id}">Reorder</button></div></article>`).join('')
      || empty('No orders here yet','Your orders will appear here after checkout.',button('Browse the collection','store'));
  }
  return {hydrate, header, collection, view, get wishlistCount(){return shop.wishlist.length;}, cards, product, productPage, cartBody, checkoutPage, confirmation, orderCards, addItem,
    showCart, paymentValue, get checkoutStep(){return shop.step;}, get coupon(){return shop.coupon;},
    renderConfirmation(order){shop.confirmed=order;state.tab='confirmation';render();window.scrollTo(0,0);}};
}
