import PrimaryButton from "@/Components/PrimaryButton";
import GuestLayout from "@/Layouts/GuestLayout";
import { Head } from "@inertiajs/react";
import { useState } from "react";

export default function Login({ status }) {
    const [selectedOption, setSelectedOption] = useState(null);

    const handleAdminLogin = () => {
        window.location.href = route('login');
    };

    const handleSuperAdminLogin = () => {
        window.location.href = route('login');
    };

    return (
        <GuestLayout>
            <Head title="Login Options" />
            {status && (
                <div className="mb-4 text-sm font-medium text-green-600">
                    {status}
                </div>
            )}

            <div className="w-full flex flex-col items-center max-w-md mx-auto bg-white border border-slate-200/90 dark:border-slate-800 dark:bg-slate-900 rounded-2xl shadow-sm p-8">
                <p className="text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-600 dark:text-emerald-400 mb-1">
                    Construction ERP
                </p>
                <h2 className="text-2xl font-bold text-center text-slate-900 dark:text-white mb-8">
                    Select Login Type
                </h2>

                <div className="w-full space-y-4">
                    <PrimaryButton
                        className="w-full justify-center rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 py-3 text-base font-semibold shadow-sm"
                        onClick={handleAdminLogin}
                    >
                        Login as Admin/Member
                    </PrimaryButton>

                    <PrimaryButton
                        className="w-full justify-center rounded-xl bg-emerald-600 hover:bg-emerald-500 focus:bg-emerald-700 py-3 text-base font-semibold shadow-sm"
                        onClick={handleSuperAdminLogin}
                    >
                        Login as Super Admin
                    </PrimaryButton>
                </div>

                <div className="mt-6 text-sm text-gray-600 dark:text-gray-400">
                    Select your login type to continue
                </div>
            </div>
        </GuestLayout>
    );
}
