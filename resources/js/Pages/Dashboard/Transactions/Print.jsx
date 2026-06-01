import React from "react";
import { Head, Link } from "@inertiajs/react";
import { IconArrowLeft, IconPrinter, IconExternalLink } from "@tabler/icons-react";
import { formatDateTime } from "@/Utils/DateHelper";

export default function Print({ transaction }) {
    // Format harga tanpa simbol Rp agar lebih hemat space di struk (opsional) atau tetap pakai
    const formatPrice = (price = 0) =>
        Number(price || 0).toLocaleString("id-ID", {
            minimumFractionDigits: 0,
        });

    const items = transaction?.details ?? [];

    const paymentLabels = {
        cash: "TUNAI",
        midtrans: "MIDTRANS",
        xendit: "XENDIT",
    };
    const paymentMethodKey = (transaction?.payment_method || "cash").toLowerCase();
    const paymentMethodLabel = paymentLabels[paymentMethodKey] ?? "TUNAI";

    const isNonCash = paymentMethodKey !== "cash";
    const showPaymentLink = isNonCash && transaction.payment_url;

    return (
        <>
            <Head title={`Print-Invoice-${transaction.invoice}`} />

            <style dangerouslySetInnerHTML={{ __html: `
                @media print {
                    @page { margin: 0; }
                    body { margin: 0; -webkit-print-color-adjust: exact; font-family: 'Courier New', Courier, monospace; }
                    .thermal-receipt {
                        width: 72mm; /* Standar rata-rata printer thermal */
                        padding: 0 2mm;
                        margin: 0;
                        color: black !important;
                    }
                    .print-hidden { display: none !important; }
                }
                .font-mono-receipt {
                    font-family: 'Courier New', Courier, monospace;
                    line-height: 1.2;
                }
            `}} />

            <div className="min-h-screen bg-gray-100 py-4 px-4 print:bg-white print:p-0 print:min-h-0 font-mono-receipt">
                <div className="max-w-[300px] mx-auto print:max-w-none print:m-0">
                    
                    {/* Tombol Navigasi - Tersembunyi saat Print */}
                    <div className="flex flex-col gap-2 mb-4 print:hidden">
                        <Link href={route("transactions.index")} className="flex items-center gap-2 text-sm text-gray-600 border p-2 rounded justify-center">
                            <IconArrowLeft size={16} /> Kembali
                        </Link>
                        <button onClick={() => window.print()} className="bg-indigo-600 text-white p-2 rounded flex items-center gap-2 justify-center font-sans">
                            <IconPrinter size={16} /> CETAK STRUK
                        </button>
                    </div>

                    {/* Receipt Content */}
                    <div className="thermal-receipt bg-white mx-auto p-2 print:p-0 text-[12px] uppercase">
                        {/* Header Toko */}
                        <div className="text-center mb-2 mt-5">
                            <img src="/assets/logo/logo_DR.png" alt="Logo" className="h-8 mx-auto mb-1 grayscale" />
                        </div>

                        <div className="border-b border-dashed border-black mb-1"></div>

                        {/* Metadata Transaksi */}
                        <div className="space-y-0 text-[11px] mb-1">
                            <div className="flex justify-between">
                                <span>NO: {transaction.invoice}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>TGL: {formatDateTime(transaction.created_at)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>KASIR: {transaction.cashier?.name?.substring(0, 15) ?? "-"}</span>
                            </div>
                        </div>

                        <div className="border-b border-dashed border-black mb-1"></div>

                        {/* Item List */}
                        <div className="mb-1">
                            {items.map((item, index) => (
                                <div key={index} className="mb-2">
                                    <div className="flex justify-between">
                                        <span className="w-[70%] leading-tight">{item.product?.title}</span>
                                        <span>{formatPrice(item.price * item.quantity)}</span>
                                    </div>
                                    <div className="text-[10px] pl-2">
                                        {item.quantity} PCS X {formatPrice(item.price)}
                                        {item.discount > 0 && (
                                            <span className="ml-2">DSK: -{formatPrice(item.discount)}</span>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="border-b border-dashed border-black mb-1"></div>

                        {/* Summary Section */}
                        <div className="space-y-0 text-[11px]">
                            <div className="flex justify-between">
                                <span>TOTAL ITEM:</span>
                                <span>{items.reduce((acc, item) => acc + Number(item.quantity), 0)}</span>
                            </div>
                            <div className="flex justify-between font-bold text-sm">
                                <span>GRAND TOTAL:</span>
                                <span>{formatPrice(transaction.grand_total)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>{paymentMethodLabel}:</span>
                                <span>{formatPrice(transaction.cash)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>KEMBALI:</span>
                                <span>{formatPrice(transaction.change)}</span>
                            </div>
                        </div>

                        <div className="border-b border-dashed border-black my-2"></div>

                        {/* Footer */}
                        <div className="text-center text-[10px] space-y-1">
                            <p className="font-bold">TERIMA KASIH</p>
                            <p>ATAS KUNJUNGAN ANDA</p>
                            {transaction.payment_reference && (
                                <p className="mt-1">REF: {transaction.payment_reference}</p>
                            )}
                        </div>
                        
                        {/* Spasi Akhir (agar tidak terpotong pisau printer) */}
                        <div className="h-8"></div>
                    </div>
                </div>
            </div>
        </>
    );
}