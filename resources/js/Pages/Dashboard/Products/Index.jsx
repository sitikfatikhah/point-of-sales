import React, { useEffect, useState } from 'react'
import DashboardLayout from '@/Layouts/DashboardLayout'
import { Head, usePage, router } from '@inertiajs/react'
import Button from '@/Components/Dashboard/Button'
import Input from '@/Components/Dashboard/Input'
import Card from '@/Components/Dashboard/Card'
import {
  IconCirclePlus,
  IconDatabaseOff,
  IconPencilCog,
  IconTrash,
  IconSearch,
  IconFilter,
  IconFilterOff,
  IconBox,
} from '@tabler/icons-react'
import Table from '@/Components/Dashboard/Table'
import Pagination from '@/Components/Dashboard/Pagination'
import Barcode from '@/Components/Dashboard/Barcode'

const defaultFilters = {
  search: '',
  barcode: '',
  per_page: '10',
}

// Helper to sanitize filter values
const sanitizeFilters = (filters) => {
  const sanitized = { ...defaultFilters }
  if (filters) {
    Object.keys(defaultFilters).forEach((key) => {
      sanitized[key] = filters[key] ?? defaultFilters[key]
    })
  }
  return sanitized
}

export default function Index({ products, filters }) {
  const { errors } = usePage().props

  const [filterData, setFilterData] = useState(() => sanitizeFilters(filters))

  useEffect(() => {
    setFilterData(sanitizeFilters(filters))
  }, [filters])

  const handleFilterChange = (field, value) => {
    setFilterData((prev) => ({
      ...prev,
      [field]: value,
    }))
  }

  const applyFilters = (e) => {
    e?.preventDefault()
    router.get(route('products.index'), filterData, {
      preserveScroll: true,
      preserveState: true,
    })
  }

  const resetFilters = () => {
    setFilterData(defaultFilters)
    router.get(route('products.index'), defaultFilters, {
      preserveScroll: true,
      preserveState: true,
      replace: true,
    })
  }

  const handleKeyDown = (e) => {
    if (e.key === 'Enter') applyFilters()
  }

  const hasActiveFilters =
    filterData.search !== defaultFilters.search ||
    filterData.barcode !== defaultFilters.barcode ||
    filterData.per_page !== defaultFilters.per_page

  const rows = products?.data ?? []
  const links = products?.links ?? []
  const currentPage = products?.current_page ?? 1
  const perPage = products?.per_page ? Number(products.per_page) : Number(defaultFilters.per_page)
  const total = products?.total ?? 0
  const from = products?.from ?? 0
  const to = products?.to ?? 0

  return (
    <>
      <Head title="Produk" />

      <div className="space-y-4">
        {/* Filter Section */}

        <Card
          title="Filter Data Produk"
          icon={<IconFilter size={18} />}
          form={applyFilters}
          footer={
            <div className="flex flex-col gap-2 sm:flex-row sm:justify-between sm:items-center">
              <div className="text-sm text-gray-500 dark:text-gray-400">
                {total > 0 ? (
                  <>Menampilkan {from} - {to} dari {total} data</>
                ) : (
                  <>Tidak ada data</>
                )}
              </div>

              <div className="flex flex-col gap-2 sm:flex-row">
                {hasActiveFilters && (
                  <Button
                    type="button"
                    label="Reset Filter"
                    variant="outline"
                    icon={<IconFilterOff size={18} />}
                    onClick={resetFilters}
                  />
                )}
                <Button
                  type="submit"
                  label="Cari"
                  icon={<IconSearch size={18} />}
                  variant="primary"
                />
              </div>
            </div>
          }
        >
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            <div className="lg:col-span-2">
              <Input
                type="text"
                label="Cari Produk"
                value={filterData.search}
                onChange={(e) => handleFilterChange('search', e.target.value)}
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                Data per Halaman
              </label>
              <select
                className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-gray-900 dark:text-gray-100 focus:border-blue-500 focus:ring-blue-500 transition-colors"
                value={filterData.per_page}
                onChange={(e) => handleFilterChange('per_page', e.target.value)}
              >
                <option value="5">5</option>
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
                <option value="100">100</option>
              </select>
            </div>

            <div className="flex items-end">
              <Button
                type="link"
                icon={<IconCirclePlus size={20} strokeWidth={1.5} />}
                variant="primary"
                label="Tambah Data Produk"
                href={route('products.create')}
                className="w-full"
              />
            </div>
          </div>
        </Card>

        {/* Table Section */}
        <Table.Card title="Data Produk" icon={<IconBox size={18} />}>
          <Table>
            <Table.Thead>
              <tr>
                <Table.Th className="w-10 text-center">No</Table.Th>
                <Table.Th>Kode</Table.Th>
                <Table.Th>Kategori</Table.Th>
                <Table.Th>Nama</Table.Th>
                {/*<Table.Th>Harga Beli</Table.Th>*/}
                <Table.Th>Harga Jual</Table.Th>
                {/*<Table.Th>Stok</Table.Th>*/}
                <Table.Th className="w-24 text-center">Aksi</Table.Th>
              </tr>
            </Table.Thead>

            <Table.Tbody>
              {rows.length ? (
                rows.map((product, index) => (
                  <tr key={product.id} className="hover:bg-slate-50 dark:hover:bg-slate-900 transition-colors">
                    <Table.Td className="text-center font-medium">
                      {index + 1 + (currentPage - 1) * perPage}
                    </Table.Td>

                    <Table.Td>
                      {product.barcode ? (
                        <Barcode
                          value={product.barcode}
                          format="CODE39"
                          width={2}
                          height={20}
                        />
                      ) : (
                        <span className="text-gray-400 italic">-</span>
                      )}
                    </Table.Td>

                    <Table.Td>
                      {product.category?.name ?? <span className="text-gray-400 italic">-</span>}
                    </Table.Td>

                    <Table.Td className="font-semibold text-gray-900 dark:text-gray-100">
                      {product.description ?? product.title ?? <span className="text-gray-400 italic">-</span>}
                    </Table.Td>

                    {/*<Table.Td>{product.buy_price ?? <span className="text-gray-400 italic">-</span>}</Table.Td>*/}
                    <Table.Td>{product.sell_price ?? <span className="text-gray-400 italic">-</span>}</Table.Td>
                    {/*<Table.Td>{product.stock ?? <span className="text-gray-400 italic">-</span>}</Table.Td>*/}

                    <Table.Td>
                      <div className="flex justify-center gap-2">
                        <Button
                          type="edit"
                          variant="warning"
                          size="sm"
                          icon={<IconPencilCog size={16} />}
                          href={route('products.edit', product.id)}
                          title="Edit"
                        />
                        <Button
                          type="delete"
                          variant="danger"
                          size="sm"
                          icon={<IconTrash size={16} />}
                          url={route('products.destroy', product.id)}
                          title="Hapus"
                        />
                      </div>
                    </Table.Td>
                  </tr>
                ))
              ) : (
                <Table.Empty
                  colSpan={8}
                  message={
                    <div className="flex flex-col items-center justify-center py-8">
                      <IconDatabaseOff size={48} strokeWidth={1.5} className="text-gray-300 dark:text-gray-600 mb-3" />
                      <p className="text-gray-500 dark:text-gray-400 font-medium mb-1">
                        Data Produk Tidak Ditemukan
                      </p>
                      <p className="text-gray-400 dark:text-gray-500 text-sm">
                        {hasActiveFilters
                          ? 'Coba ubah filter pencarian Anda'
                          : 'Belum ada data produk. Silakan tambah produk baru.'}
                      </p>

                      {hasActiveFilters && (
                        <Button
                          type="button"
                          label="Reset Filter"
                          variant="outline"
                          icon={<IconFilterOff size={16} />}
                          onClick={resetFilters}
                          className="mt-3"
                        />
                      )}
                    </div>
                  }
                />
              )}
            </Table.Tbody>
          </Table>
          {products?.data?.length > 0 && (
              <div className="p-4 border-t border-slate-200 dark:border-slate-700">
                  <Pagination links={products.links} />
              </div>
              )}
          </Table.Card>
          {/* Pagination */}
          {(products?.last_page ?? 1) > 1 && <Pagination meta={products} />}
        </div>
    </>
  )
}

Index.layout = (page) => <DashboardLayout>{page}</DashboardLayout>
