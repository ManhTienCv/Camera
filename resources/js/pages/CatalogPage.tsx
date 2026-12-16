import React, { useEffect, useState, useMemo } from 'react';
import { motion } from 'framer-motion';
import { SlidersHorizontal, ChevronDown, Sparkles, ArrowRight, X } from 'lucide-react';
import type { Page, Product, Category } from '../types';
import { ProductCard } from '../components/ProductCard';
import { api } from '../lib/api';

interface Props {
  onNavigate: (page: Page) => void;
  categories: Category[];
  categorySlug?: string;
  brand?: string;
}

type SortOption = 'featured' | 'best-seller' | 'price-asc' | 'price-desc' | 'rating' | 'newest';

const sortLabels: Record<SortOption, string> = {
  featured: 'Nổi bật',
  'best-seller': 'Bán chạy nhất 🔥',
  'price-asc': 'Giá thấp đến cao',
  'price-desc': 'Giá cao đến thấp',
  rating: 'Đánh giá cao',
  newest: 'Mới nhất',
};

export function CatalogPage({ onNavigate, categories, categorySlug, brand }: Props) {
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [selectedCategory, setSelectedCategory] = useState<string | null>(categorySlug || null);
  const [selectedBrands, setSelectedBrands] = useState<string[]>(brand ? [brand] : []);
  const [sort, setSort] = useState<SortOption>('featured');
  const [showFilters, setShowFilters] = useState(false);
  const [priceRange, setPriceRange] = useState<[number, number]>([0, 200000000]);

  useEffect(() => {
    if (!showFilters) return;
    const originalOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setShowFilters(false);
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      document.body.style.overflow = originalOverflow;
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [showFilters]);

  const activeFilterCount =
    (selectedCategory ? 1 : 0) +
    selectedBrands.length +
    (priceRange[0] > 0 || priceRange[1] < 200000000 ? 1 : 0);

  const handleResetAllFilters = () => {
    setSelectedCategory(null);
    setSelectedBrands([]);
    setPriceRange([0, 200000000]);
  };

  useEffect(() => {
    setSelectedCategory(categorySlug || null);
  }, [categorySlug]);

  useEffect(() => {
    if (brand) {
      setSelectedBrands([brand]);
    }
  }, [brand]);

  const [allBrands, setAllBrands] = useState<string[]>([]);
  const [fetchError, setFetchError] = useState<string | null>(null);

  const loadCatalogData = async (bypassCache: boolean = false) => {
    try {
      setLoading(true);
      setFetchError(null);
      const [prods, bList] = await Promise.all([
        api.getProducts({ refresh: bypassCache }),
        api.getBrands().catch(() => []),
      ]);
      setProducts(prods || []);
      if (bList && bList.length > 0) {
        setAllBrands(bList.map((b) => b.name));
      }
    } catch (err: any) {
      console.error('Failed to load catalog data:', err);
      setFetchError(
        err?.message || 'Không thể kết nối tới máy chủ để tải danh sách sản phẩm. Vui lòng thử lại.'
      );
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadCatalogData(false);
  }, []);

  const brands = useMemo(() => {
    if (allBrands.length > 0) return allBrands;
    return Array.from(new Set(products.map((p) => p.brand))).filter(Boolean).sort();
  }, [allBrands, products]);

  const safeCategories = useMemo(() => (Array.isArray(categories) ? categories : []), [categories]);

  const activeCategory = useMemo(() => {
    return safeCategories.find((c) => c.slug === selectedCategory);
  }, [safeCategories, selectedCategory]);

  const categoryFiltered = useMemo(() => {
    if (!selectedCategory) return products;
    return products.filter((p) => {
      if (activeCategory) {
        return (
          String(p.category_id) === String(activeCategory.id) ||
          (p.category_name && p.category_name.toLowerCase() === activeCategory.name.toLowerCase())
        );
      }
      return true;
    });
  }, [products, selectedCategory, activeCategory]);

  const filtered = useMemo(() => {
    let result = [...categoryFiltered];
    if (selectedBrands.length > 0) {
      result = result.filter((p) => selectedBrands.includes(p.brand));
    }
    result = result.filter((p) => p.price >= priceRange[0] && p.price <= priceRange[1]);

    // Instantaneous client-side sorting (0ms delay, zero network round-trip)
    result.sort((a, b) => {
      switch (sort) {
        case 'price-asc':
          return a.price - b.price;
        case 'price-desc':
          return b.price - a.price;
        case 'rating':
          return (b.rating || 0) - (a.rating || 0);
        case 'best-seller':
          return (Number(b.sales_count) || 0) - (Number(a.sales_count) || 0) || (b.rating || 0) - (a.rating || 0);
        case 'newest':
          return (b.is_new ? 1 : 0) - (a.is_new ? 1 : 0) || Number(b.id) - Number(a.id);
        case 'featured':
        default:
          return (b.is_featured ? 1 : 0) - (a.is_featured ? 1 : 0);
      }
    });

    return result;
  }, [categoryFiltered, selectedBrands, priceRange, sort]);

  const toggleBrand = (brand: string) => {
    setSelectedBrands((prev) =>
      prev.includes(brand) ? prev.filter((b) => b !== brand) : [...prev, brand]
    );
  };

  const [currentPage, setCurrentPage] = useState(1);
  const [itemsPerPage, setItemsPerPage] = useState(10);

  useEffect(() => {
    setCurrentPage(1);
  }, [selectedCategory, selectedBrands, priceRange, sort]);

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginatedFiltered = filtered.slice(
    (currentPage - 1) * itemsPerPage,
    currentPage * itemsPerPage
  );

  return (
    <div className="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      {/* Breadcrumb */}
      <div className="flex items-center gap-2 text-sm text-ink-400 dark:text-ink-500 mb-4">
        <button onClick={() => onNavigate({ name: 'home' })} className="hover:text-ink-700 dark:hover:text-cream-200">
          Trang chủ
        </button>
        <span>/</span>
        <button onClick={() => onNavigate({ name: 'catalog' })} className="hover:text-ink-700 dark:hover:text-cream-200">
          Sản phẩm
        </button>
        {activeCategory && (
          <>
            <span>/</span>
            <span className="text-ink-700 dark:text-cream-300 font-semibold">{activeCategory.name}</span>
          </>
        )}
      </div>

      <h1 className="font-display font-bold text-3xl text-ink-900 dark:text-cream-50 mb-2">
        {activeCategory ? activeCategory.name : 'Tất cả sản phẩm Máy ảnh'}
      </h1>
      <p className="text-ink-400 dark:text-ink-400 mb-6">
        {activeCategory?.description || 'Khám phá bộ sưu tập máy ảnh, ống kính và phụ kiện chuyên nghiệp'}
      </p>

      {/* Banner Trợ lý AI Tư vấn chọn máy 60s */}
      <div
        onClick={() => window.dispatchEvent(new Event('camerahub_open_selector'))}
        className="mb-8 p-4 sm:p-5 rounded-3xl bg-gradient-to-r from-accent-500/10 via-accent-500/5 to-transparent dark:from-accent-500/15 dark:via-accent-950/20 dark:to-transparent border border-accent-300/70 dark:border-accent-800/80 flex items-center justify-between gap-4 cursor-pointer hover:border-accent-500 hover:shadow-xs transition-all group"
      >
        <div className="flex items-center gap-3.5">
          <div className="w-10 h-10 rounded-2xl bg-accent-500 text-white flex items-center justify-center shrink-0 shadow-xs group-hover:scale-105 transition-transform">
            <Sparkles size={18} className="animate-pulse" />
          </div>
          <div>
            <p className="text-xs sm:text-sm font-bold text-ink-900 dark:text-cream-50 group-hover:text-accent-500 transition-colors">
              Bạn đang băn khoăn chưa biết chọn dòng máy hay ống kính nào?
            </p>
            <p className="text-[11px] sm:text-xs text-ink-500 dark:text-cream-400 mt-0.5">
              Trợ lý AI của CameraHub tư vấn combo chuẩn nhu cầu & ngân sách chỉ trong 60 giây.
            </p>
          </div>
        </div>
        <div className="hidden sm:flex items-center gap-1.5 px-4 py-2 rounded-full bg-accent-500 hover:bg-accent-600 text-white text-xs font-bold shrink-0 shadow-xs transition-colors">
          <span>Tìm máy ngay</span>
          <ArrowRight size={13} />
        </div>
      </div>

      {/* Category pills with Framer Motion Shared Layout Gliding Capsule */}
      <div className="flex flex-wrap gap-2.5 mb-8">
        <button
          type="button"
          onClick={() => setSelectedCategory(null)}
          className={`relative px-5 py-2.5 rounded-full text-sm font-bold border transition-colors duration-200 cursor-pointer ${
            !selectedCategory
              ? 'text-white border-transparent'
              : 'bg-white dark:bg-ink-900 text-ink-700 dark:text-cream-200 border-cream-200 dark:border-ink-800 hover:border-cream-300 dark:hover:border-ink-700 hover:bg-cream-50 dark:hover:bg-ink-800 shadow-2xs'
          }`}
        >
          {!selectedCategory && (
            <motion.div
              layoutId="category-pills-active-capsule"
              className="absolute inset-0 bg-ink-900 dark:bg-accent-500 rounded-full shadow-xs z-0"
              transition={{
                type: 'spring',
                stiffness: 380,
                damping: 30,
                mass: 0.8,
              }}
            />
          )}
          <span className="relative z-10">Tất cả</span>
        </button>
        {categories.map((cat) => (
          <button
            type="button"
            key={cat.id}
            onClick={() => setSelectedCategory(cat.slug)}
            className={`relative px-5 py-2.5 rounded-full text-sm font-bold border transition-colors duration-200 cursor-pointer ${
              selectedCategory === cat.slug
                ? 'text-white border-transparent'
                : 'bg-white dark:bg-ink-900 text-ink-700 dark:text-cream-200 border-cream-200 dark:border-ink-800 hover:border-cream-300 dark:hover:border-ink-700 hover:bg-cream-50 dark:hover:bg-ink-800 shadow-2xs'
            }`}
          >
            {selectedCategory === cat.slug && (
              <motion.div
                layoutId="category-pills-active-capsule"
                className="absolute inset-0 bg-ink-900 dark:bg-accent-500 rounded-full shadow-xs z-0"
                transition={{
                  type: 'spring',
                  stiffness: 380,
                  damping: 30,
                  mass: 0.8,
                }}
              />
            )}
            <span className="relative z-10">{cat.name}</span>
          </button>
        ))}
      </div>

      <div className="flex gap-8">
        {/* Sidebar Filters - Desktop */}
        <aside className="hidden lg:block w-64 shrink-0">
          <div className="sticky top-24 space-y-6">
            <div className="card p-5">
              <h3 className="font-display font-semibold text-ink-800 dark:text-cream-100 mb-4">Thương hiệu</h3>
              <div className="space-y-2.5">
                {brands.length === 0 ? (
                  <p className="text-xs text-ink-400">Đang cập nhật thương hiệu...</p>
                ) : (
                  brands.map((brand) => (
                    <label key={brand} className="flex items-center gap-2.5 cursor-pointer group">
                      <input
                        type="checkbox"
                        checked={selectedBrands.includes(brand)}
                        onChange={() => toggleBrand(brand)}
                        className="w-4 h-4 rounded border-ink-300 dark:border-ink-700 text-accent-500 focus:ring-accent-400 cursor-pointer"
                      />
                      <span className="text-sm text-ink-600 dark:text-ink-300 group-hover:text-ink-800 dark:group-hover:text-cream-100 transition-colors">{brand}</span>
                    </label>
                  ))
                )}
              </div>
            </div>

            <div className="card p-5">
              <h3 className="font-display font-semibold text-ink-800 dark:text-cream-100 mb-4">Khoảng giá</h3>
              <div className="space-y-3">
                {[
                  { label: 'Dưới 25 triệu', min: 0, max: 25000000 },
                  { label: '25 - 50 triệu', min: 25000000, max: 50000000 },
                  { label: '50 - 70 triệu', min: 50000000, max: 70000000 },
                  { label: 'Trên 70 triệu', min: 70000000, max: 200000000 },
                ].map((range) => (
                  <label key={range.label} className="flex items-center gap-2.5 cursor-pointer group">
                    <input
                      type="radio"
                      name="price"
                      checked={priceRange[0] === range.min && priceRange[1] === range.max}
                      onChange={() => setPriceRange([range.min, range.max])}
                      className="w-4 h-4 border-ink-300 dark:border-ink-700 text-accent-500 focus:ring-accent-400 cursor-pointer"
                    />
                    <span className="text-sm text-ink-600 dark:text-ink-300 group-hover:text-ink-800 dark:group-hover:text-cream-100 transition-colors">{range.label}</span>
                  </label>
                ))}
                <button
                  onClick={() => setPriceRange([0, 200000000])}
                  className="text-xs text-accent-500 dark:text-accent-400 hover:underline pt-2 block cursor-pointer"
                >
                  Xóa bộ lọc giá
                </button>
              </div>
            </div>
          </div>
        </aside>

        {/* Main content */}
        <div className="flex-1">
          {/* Toolbar */}
          <div className="flex items-center justify-between mb-6">
            <p className="text-sm text-ink-500 dark:text-ink-400">
              {loading ? 'Đang tải...' : `Hiển thị ${paginatedFiltered.length} / ${filtered.length} sản phẩm`}
            </p>
            <div className="flex items-center gap-3">
              <button
                type="button"
                onClick={() => setShowFilters(true)}
                className="lg:hidden flex items-center gap-2 px-4 py-2 bg-white dark:bg-ink-900 border border-ink-200 dark:border-ink-700 rounded-xl text-sm font-medium text-ink-800 dark:text-cream-100 cursor-pointer active:scale-95 transition-all"
              >
                <SlidersHorizontal size={16} />
                <span>Lọc</span>
                {activeFilterCount > 0 && (
                  <span className="min-w-[18px] h-[18px] px-1 rounded-full bg-accent-500 text-white text-[11px] font-bold flex items-center justify-center">
                    {activeFilterCount}
                  </span>
                )}
              </button>
              <div className="relative">
                <select
                  value={sort}
                  onChange={(e) => setSort(e.target.value as SortOption)}
                  className="appearance-none pl-4 pr-10 py-2.5 bg-white dark:bg-ink-900 border border-ink-200 dark:border-ink-700 rounded-xl text-sm font-medium text-ink-800 dark:text-cream-100 focus:outline-none focus:border-accent-500 cursor-pointer shadow-2xs"
                >
                  {Object.entries(sortLabels).map(([val, label]) => (
                    <option key={val} value={val}>{label}</option>
                  ))}
                </select>
                <ChevronDown size={16} className="absolute right-3 top-1/2 -translate-y-1/2 text-ink-400 pointer-events-none" />
              </div>
            </div>
          </div>

          {/* Products grid */}
          {loading ? (
            <div className="grid grid-cols-2 md:grid-cols-3 gap-4 lg:gap-6">
              {Array.from({ length: 6 }).map((_, i) => (
                <div key={i} className="card p-4 animate-pulse">
                  <div className="aspect-square bg-cream-200 rounded-xl mb-4" />
                  <div className="h-3 bg-cream-200 rounded mb-2" />
                  <div className="h-3 bg-cream-200 rounded w-2/3 mb-4" />
                  <div className="h-4 bg-cream-200 rounded w-1/2" />
                </div>
              ))}
            </div>
          ) : fetchError ? (
            <div className="card p-10 text-center space-y-4 border-rose-200 dark:border-rose-900/60">
              <p className="font-bold text-base text-rose-700 dark:text-rose-300">
                Không thể tải danh sách sản phẩm
              </p>
              <p className="text-sm text-ink-500 dark:text-ink-400 max-w-md mx-auto">
                {fetchError}
              </p>
              <button
                type="button"
                onClick={() => loadCatalogData(true)}
                className="btn-accent px-6 py-2.5 text-sm font-bold cursor-pointer"
              >
                Thử lại
              </button>
            </div>
          ) : filtered.length === 0 ? (
            <div className="card p-12 text-center">
              <p className="text-ink-400 mb-4">Không tìm thấy sản phẩm phù hợp</p>
              <button
                onClick={() => {
                  setSelectedBrands([]);
                  setPriceRange([0, 200000000]);
                }}
                className="btn-secondary"
              >
                Xóa bộ lọc
              </button>
            </div>
          ) : (
            <>
              <div className="grid grid-cols-2 md:grid-cols-3 gap-4 lg:gap-6">
                {paginatedFiltered.map((p) => (
                  <ProductCard key={p.id} product={p} onView={(slug) => onNavigate({ name: 'product', slug })} />
                ))}
              </div>

              {/* Storefront Pagination Controls */}
              {filtered.length > 0 && (
                <div className="mt-10 bg-white dark:bg-ink-900 rounded-2xl border border-cream-200 dark:border-ink-800 p-4 px-6 flex flex-wrap items-center justify-between gap-4 shadow-xs">
                  <div className="flex flex-wrap items-center gap-3 text-xs text-ink-600 dark:text-ink-300 font-medium">
                    <div>
                      Hiển thị{' '}
                      <span className="font-bold text-ink-900 dark:text-cream-100">
                        {(currentPage - 1) * itemsPerPage + 1}
                      </span>{' '}
                      -{' '}
                      <span className="font-bold text-ink-900 dark:text-cream-100">
                        {Math.min(currentPage * itemsPerPage, filtered.length)}
                      </span>{' '}
                      trên{' '}
                      <span className="font-bold text-ink-900 dark:text-cream-100">{filtered.length}</span> sản phẩm
                    </div>

                    <div className="flex items-center gap-1.5 border-l border-cream-200 dark:border-ink-700 pl-3">
                      <span className="text-[11px] text-ink-400 dark:text-ink-400">Hiển thị:</span>
                      <select
                        value={itemsPerPage}
                        onChange={(e) => {
                          setItemsPerPage(Number(e.target.value));
                          setCurrentPage(1);
                        }}
                        className="px-2 py-1 bg-white dark:bg-ink-800 border border-cream-200 dark:border-ink-700 rounded-lg text-xs font-bold text-ink-800 dark:text-cream-100 focus:outline-none focus:border-accent-500 cursor-pointer shadow-2xs"
                      >
                        <option value={10}>10 sản phẩm / trang</option>
                        <option value={20}>20 sản phẩm / trang</option>
                        <option value={30}>30 sản phẩm / trang</option>
                      </select>
                    </div>
                  </div>

                  {totalPages > 1 && (
                    <div className="flex items-center gap-1.5">
                      <button
                        onClick={() => {
                          setCurrentPage((p) => Math.max(1, p - 1));
                          window.scrollTo({ top: 0, behavior: 'smooth' });
                        }}
                        disabled={currentPage === 1}
                        className="px-3.5 py-1.5 bg-white dark:bg-ink-800 border border-cream-300 dark:border-ink-700 rounded-xl text-xs font-semibold text-ink-700 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all cursor-pointer shadow-2xs"
                      >
                        ‹ Trước
                      </button>

                      {Array.from({ length: totalPages }, (_, i) => i + 1).map((pageNum) => (
                        <button
                          key={pageNum}
                          onClick={() => {
                            setCurrentPage(pageNum);
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                          }}
                          className={`w-8 h-8 rounded-xl text-xs font-bold transition-all cursor-pointer ${
                            currentPage === pageNum
                              ? 'bg-ink-900 dark:bg-accent-500 text-white shadow-xs'
                              : 'bg-white dark:bg-ink-800 text-ink-700 dark:text-cream-200 border border-cream-300 dark:border-ink-700 hover:bg-cream-100 dark:hover:bg-ink-700'
                          }`}
                        >
                          {pageNum}
                        </button>
                      ))}

                      <button
                        onClick={() => {
                          setCurrentPage((p) => Math.min(totalPages, p + 1));
                          window.scrollTo({ top: 0, behavior: 'smooth' });
                        }}
                        disabled={currentPage === totalPages}
                        className="px-3.5 py-1.5 bg-white dark:bg-ink-800 border border-cream-300 dark:border-ink-700 rounded-xl text-xs font-semibold text-ink-700 dark:text-cream-200 hover:bg-cream-100 dark:hover:bg-ink-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all cursor-pointer shadow-2xs"
                      >
                        Sau ›
                      </button>
                    </div>
                  )}
                </div>
              )}
            </>
          )}
        </div>
      </div>

      {/* Mobile Filter Drawer (lg:hidden) */}
      {showFilters && (
        <div
          className="fixed inset-0 z-50 lg:hidden flex justify-end"
          role="dialog"
          aria-modal="true"
          aria-label="Bộ lọc sản phẩm"
        >
          {/* Backdrop */}
          <div
            className="fixed inset-0 bg-ink-950/50 backdrop-blur-xs transition-opacity"
            onClick={() => setShowFilters(false)}
          />

          {/* Slide-over Panel */}
          <div className="relative z-10 w-full max-w-[340px] h-full bg-white dark:bg-ink-900 shadow-2xl flex flex-col border-l border-cream-200 dark:border-ink-800 animate-fade-in">
            {/* Drawer Header */}
            <div className="flex items-center justify-between px-5 py-4 border-b border-cream-200 dark:border-ink-800 shrink-0">
              <div className="flex items-center gap-2">
                <SlidersHorizontal size={18} className="text-accent-500" />
                <h2 className="font-display font-bold text-base text-ink-900 dark:text-cream-50">
                  Bộ lọc sản phẩm
                </h2>
                {activeFilterCount > 0 && (
                  <span className="px-2 py-0.5 rounded-full bg-accent-50 dark:bg-accent-950/60 text-accent-600 dark:text-accent-400 text-xs font-bold">
                    {activeFilterCount}
                  </span>
                )}
              </div>
              <button
                type="button"
                onClick={() => setShowFilters(false)}
                className="w-8 h-8 rounded-xl flex items-center justify-center text-ink-500 hover:text-ink-900 dark:text-ink-400 dark:hover:text-cream-100 hover:bg-cream-100 dark:hover:bg-ink-800 cursor-pointer"
                aria-label="Đóng bộ lọc"
              >
                <X size={18} />
              </button>
            </div>

            {/* Drawer Scrollable Body */}
            <div className="flex-1 overflow-y-auto px-5 py-4 space-y-6">
              {/* 1. Danh mục */}
              <div>
                <h3 className="font-display font-semibold text-sm text-ink-800 dark:text-cream-100 mb-3">
                  Danh mục
                </h3>
                <div className="flex flex-wrap gap-2">
                  <button
                    type="button"
                    onClick={() => setSelectedCategory(null)}
                    className={`px-3 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                      !selectedCategory
                        ? 'bg-ink-900 dark:bg-accent-500 text-white border-transparent'
                        : 'bg-cream-50 dark:bg-ink-800 text-ink-700 dark:text-cream-200 border-cream-200 dark:border-ink-700'
                    }`}
                  >
                    Tất cả
                  </button>
                  {safeCategories.map((cat) => (
                    <button
                      type="button"
                      key={cat.id}
                      onClick={() => setSelectedCategory(cat.slug)}
                      className={`px-3 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                        selectedCategory === cat.slug
                          ? 'bg-ink-900 dark:bg-accent-500 text-white border-transparent'
                          : 'bg-cream-50 dark:bg-ink-800 text-ink-700 dark:text-cream-200 border-cream-200 dark:border-ink-700'
                      }`}
                    >
                      {cat.name}
                    </button>
                  ))}
                </div>
              </div>

              {/* 2. Thương hiệu */}
              <div className="pt-4 border-t border-cream-200 dark:border-ink-800">
                <h3 className="font-display font-semibold text-sm text-ink-800 dark:text-cream-100 mb-3">
                  Thương hiệu
                </h3>
                <div className="grid grid-cols-2 gap-2.5">
                  {brands.length === 0 ? (
                    <p className="text-xs text-ink-400 col-span-2">Đang cập nhật thương hiệu...</p>
                  ) : (
                    brands.map((brandItem) => (
                      <label key={brandItem} className="flex items-center gap-2 cursor-pointer">
                        <input
                          type="checkbox"
                          checked={selectedBrands.includes(brandItem)}
                          onChange={() => toggleBrand(brandItem)}
                          className="w-4 h-4 rounded border-ink-300 dark:border-ink-700 text-accent-500 focus:ring-accent-400 cursor-pointer shrink-0"
                        />
                        <span className="text-sm text-ink-700 dark:text-cream-200 truncate">{brandItem}</span>
                      </label>
                    ))
                  )}
                </div>
              </div>

              {/* 3. Khoảng giá */}
              <div className="pt-4 border-t border-cream-200 dark:border-ink-800">
                <h3 className="font-display font-semibold text-sm text-ink-800 dark:text-cream-100 mb-3">
                  Khoảng giá
                </h3>
                <div className="space-y-2.5">
                  {[
                    { label: 'Tất cả mức giá', min: 0, max: 200000000 },
                    { label: 'Dưới 25 triệu', min: 0, max: 25000000 },
                    { label: '25 - 50 triệu', min: 25000000, max: 50000000 },
                    { label: '50 - 70 triệu', min: 50000000, max: 70000000 },
                    { label: 'Trên 70 triệu', min: 70000000, max: 200000000 },
                  ].map((range) => (
                    <label key={range.label} className="flex items-center gap-2.5 cursor-pointer">
                      <input
                        type="radio"
                        name="mobile-price"
                        checked={priceRange[0] === range.min && priceRange[1] === range.max}
                        onChange={() => setPriceRange([range.min, range.max])}
                        className="w-4 h-4 border-ink-300 dark:border-ink-700 text-accent-500 focus:ring-accent-400 cursor-pointer"
                      />
                      <span className="text-sm text-ink-700 dark:text-cream-200">{range.label}</span>
                    </label>
                  ))}
                </div>
              </div>
            </div>

            {/* Drawer Footer */}
            <div className="p-4 border-t border-cream-200 dark:border-ink-800 bg-cream-50/80 dark:bg-ink-950/60 flex items-center gap-3 shrink-0">
              <button
                type="button"
                onClick={handleResetAllFilters}
                className="flex-1 py-2.5 px-3 rounded-xl border border-ink-200 dark:border-ink-700 bg-white dark:bg-ink-800 text-xs font-bold text-ink-700 dark:text-cream-200 cursor-pointer active:scale-98"
              >
                Xóa bộ lọc
              </button>
              <button
                type="button"
                onClick={() => setShowFilters(false)}
                className="flex-1 py-2.5 px-3 rounded-xl bg-accent-500 hover:bg-accent-600 text-white text-xs font-bold shadow-xs cursor-pointer active:scale-98"
              >
                Áp dụng ({filtered.length})
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
