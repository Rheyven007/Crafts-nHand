// Prices are integer centavos. Keep these calculations aligned with checkout().
export function quote(subtotal, config, shipping = 'standard', coupon = '') {
  const qualifies = shipping === 'standard' && Number(config.free_shipping_threshold)>0 && subtotal>=Number(config.free_shipping_threshold);
  const fee = qualifies ? 0 : Number(shipping === 'express' ? config.express_fee : config.fee) || 0;
  const discount = coupon && coupon === config.coupon_code ? Math.round(subtotal * config.coupon_percent / 100) : 0;
  const tax = Math.round((subtotal - discount) * (config.tax_bps || 0) / 10000);
  return { subtotal, fee, discount, tax, total: subtotal - discount + fee + tax };
}

export const defaults = { query:'', category:'All pieces', categories:[], min:'', max:'', rating:'', stock:false, color:'', size:'', sort:'featured' };
const unique = values => [...new Set(values.filter(Boolean))];

export function normalizeCatalog(rows) {
  const products = new Map();
  for (const row of rows) {
    const id = Number(row.id);
    if (!products.has(id)) {
      let gallery = [];
      try { gallery = JSON.parse(row.gallery || '[]'); } catch { /* Older rows have one image. */ }
      products.set(id, {
        ...row, id, title:row.name, tags:(row.tags || '').split(',').map(tag => tag.trim()).filter(Boolean),
        images:unique([row.image, ...(Array.isArray(gallery) ? gallery : [])]),
        rating:Number(row.rating) || 0, reviewCount:Number(row.review_count) || 0,
        isNew:Boolean(Number(row.is_new)), variants:{ colors:[], sizes:[], options:[] }
      });
    }
    products.get(id).variants.options.push({
      ...row, variant_id:Number(row.variant_id), price:Number(row.price), available:Number(row.available),
      color:row.color || (!row.size ? row.variant : ''), size:row.size || '',
      originalPrice:Number(row.original_price) || 0
    });
  }
  return [...products.values()].map(product => {
    const {options} = product.variants;
    product.variants.colors = unique(options.map(v => v.color));
    product.variants.sizes = unique(options.map(v => v.size));
    return summarize(product, options);
  });
}

function summarize(product, options) {
  const cheapest = options.reduce((a,b) => a.price <= b.price ? a : b);
  const originalPrice = cheapest.originalPrice > cheapest.price ? cheapest.originalPrice : null;
  return { ...product, options, price:cheapest.price, originalPrice,
    inStock:options.some(v => v.available > 0),
    discountPercentage:originalPrice ? Math.round((1 - cheapest.price / originalPrice) * 100) : 0 };
}

export function filterCatalog(products, filters) {
  const terms = filters.query.toLowerCase().trim().split(/\s+/);
  const list = products.flatMap(product => {
    const { title, description, category, tags, rating, variants } = product;
    const searchable = [title, description, category, ...tags].join(' ').toLowerCase();
    const selected = filters.categories || [];
    if ((selected.length ? !selected.includes(category) : filters.category !== 'All pieces' && filters.category !== category) || rating < Number(filters.rating)) return [];
    const options = variants.options.filter(v => {
      const text = [searchable,v.variant,v.color,v.size,v.sku].join(' ').toLowerCase();
      return terms.every(term => text.includes(term)) && (!filters.min || v.price >= Number(filters.min)) && (!filters.max || v.price <= Number(filters.max))
        && (!filters.stock || v.available > 0) && (!filters.color || v.color === filters.color)
        && (!filters.size || v.size === filters.size);
    });
    return options.length ? [summarize(product, options)] : [];
  });
  const sorts = { low:(a,b)=>a.price-b.price, high:(a,b)=>b.price-a.price,
    rated:(a,b)=>b.rating-a.rating || b.reviewCount-a.reviewCount, newest:(a,b)=>b.id-a.id };
  if (Object.hasOwn(sorts,filters.sort)) list.sort(sorts[filters.sort]);
  return list;
}
