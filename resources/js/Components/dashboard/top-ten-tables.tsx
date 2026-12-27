import { useText } from "@/lib/bilingual";
import Box from "@mui/material/Box";
import { DataGrid, type GridColDef } from "@mui/x-data-grid";
import { bnBD } from "@mui/x-data-grid/locales";

type Row = { id: number; [field: string]: string | number | null };

/** The medicines and companies prescribed most, on the doctor and admin dashboards. */
export default function TopTenTables({
    medicines = [],
    companies = [],
}: {
    medicines?: Row[];
    companies?: Row[];
}) {
    const { t, number, isBangla } = useText();
    const id: GridColDef = {
        field: "id",
        headerName: t("ID", "আইডি"),
        width: 70,
        valueFormatter: (value) => number(Number(value)),
    };
    const company = (width: number): GridColDef => ({
        field: "company_name",
        headerName: t("Company Name", "কোম্পানির নাম"),
        width,
    });
    const used = (headerName: string): GridColDef => ({
        field: "total_used",
        headerName,
        width: 110,
        valueFormatter: (value) => number(Number(value)),
    });
    const tables: { title: string; rows: Row[]; columns: GridColDef[] }[] = [
        {
            title: t("Top Ten Medicines", "সবচেয়ে বেশি দেওয়া দশটি ওষুধ"),
            rows: medicines,
            columns: [
                id,
                {
                    field: "brand_name",
                    headerName: t("Name", "নাম"),
                    width: 150,
                },
                company(300),
                used(t("Total Used", "মোট ব্যবহার")),
            ],
        },
        {
            title: t("Top Ten Companies", "শীর্ষ দশ কোম্পানি"),
            rows: companies,
            columns: [id, company(450), used(t("Total", "মোট"))],
        },
    ];

    return (
        <div className="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
            {tables.map(({ title, rows, columns }) => (
                <div
                    key={title}
                    className="w-full min-w-0 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5"
                >
                    <h2 className="mb-3 text-base font-semibold text-foreground">
                        {title}
                    </h2>
                    <Box sx={{ height: 470, width: "100%" }}>
                        <DataGrid
                            density="compact"
                            rows={rows}
                            columns={columns}
                            hideFooter
                            localeText={
                                isBangla
                                    ? bnBD.components.MuiDataGrid.defaultProps
                                          .localeText
                                    : undefined
                            }
                        />
                    </Box>
                </div>
            ))}
        </div>
    );
}
