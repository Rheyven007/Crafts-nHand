import { icon } from './lucide-icons.js';
export { icon };
const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

export function createShopView(state) {
  let node = null;
  function publish() {
    if (!node || !node.isConnected) return;
    const count = state.cart.reduce((sum, item) => sum + Number(item.quantity), 0);
    const saved = state.shop.wishlist.length;
    node.innerHTML = `<button class="navlink shop-head-action" data-shop-action="preferences" aria-label="Language and currency">${icon('globe')}<span class="shop-preference-label">EN / PHP</span></button>
      <button class="navlink shop-head-action" data-shop-action="wishlist" aria-label="Wishlist, ${saved} saved">${icon('heart')}<span class="shop-counter">${saved}</span></button>
      <button class="navlink shop-head-action" data-shop-action="cart" aria-label="Shopping cart, ${count} items">${icon('cart')}<span class="shop-counter">${count}</span></button>`;
  }
  return { publish, mount(target) { node = target; publish(); }, unmount() { node = null; } };
}
export function renderRating(rating, count) {
  return `<span class="shop-stars">${icon('star', count > 0, 15)}</span>${count ? `<span>${Number(rating).toFixed(1)}</span> <span class="muted">(${Number(count)})</span>` : '<span>No reviews yet</span>'}`;
}
export function renderProductCard({product:p, stock, saved, photo, money}) {
  const labels = [!stock ? ['Sold out','sold'] : stock <= 3 ? ['Low stock','low'] : null, p.isNew ? ['New arrival','new'] : null, p.discountPercentage ? ['Sale','sale'] : null].filter(Boolean);
  return `<article class="market-card shop-card"><div class="shop-media">
    <button class="product-picture" data-action="product" data-id="${esc(p.id)}" aria-label="View ${esc(p.title)}">${photo}</button>
    <div class="shop-tags">${labels.map(([label,kind])=>`<span class="badge badge-${kind}">${label}</span>`).join('')}</div>
    <button class="shop-heart" data-shop-action="wish" data-id="${esc(p.id)}" aria-pressed="${saved}" aria-label="Save ${esc(p.title)}">${icon('heart',saved)}</button>
    ${stock > 0 ? `<button class="btn small shop-quick" data-action="quick-add" data-id="${esc(p.id)}">${icon(p.variants.options.length===1?'plus':'cart')}${p.variants.options.length===1?'Quick add':'Choose options'}</button>` : ''}</div>
    <div class="card-body"><span class="card-category">${esc(p.category)}</span><h3><button data-action="product" data-id="${esc(p.id)}">${esc(p.title)}</button></h3>
    <div class="shop-rating">${renderRating(p.rating,p.reviewCount)}</div><div class="shop-price"><strong>${esc(money(p.price))}</strong>${p.originalPrice?`<del>${esc(money(p.originalPrice))}</del><span class="shop-discount">${Number(p.discountPercentage)}% off</span>`:''}</div></div></article>`;
}
export function SearchDrawerResults({results, photo, money}) {
  return results.map(p=>`<button type="button" class="shop-result" data-action="product" data-id="${esc(p.id)}"><span class="shop-result-thumb">${photo(p)}</span><span><strong>${esc(p.title)}</strong><small>${esc(p.category)} · ${esc(money(p.price))}</small></span>${icon('chevron')}</button>`).join('');
}
