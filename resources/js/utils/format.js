const num = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

export const formatRupiah = (v) => {
    const n = Math.round(Number(v) || 0);
    return n < 0 ? `-Rp ${num.format(Math.abs(n))}` : `Rp ${num.format(n)}`;
};

export const formatNumber = (v) => num.format(Number(v) || 0);
