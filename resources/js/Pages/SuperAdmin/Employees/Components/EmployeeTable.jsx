import { useState, useRef, useEffect } from "react";
import { router } from "@inertiajs/react";
import Loading from "@/Components/Loading";
import NoData from "@/Components/NoData";
import EmulateUserButton from "@/Components/EmulateUserButton";
import DeleteActionButton from "@/Components/DeleteActionButton";
import { FiCamera, FiPlus, FiEye, FiX } from "react-icons/fi";

const resolveRemoveRoleUrl = (uuid) => {
    try {
        return route("super.employees.remove_role", uuid);
    } catch {
        return `/super/employees/remove-role/${uuid}`;
    }
};

export default function EmployeeTable({
    employees,
    isLoading,
    getStatusDisplay,
    handleView,
    handleEdit,
    handleDelete,
    toggleStatus,
    handleAssignRole,
    handleOpenPasswordModal,
    isProjectOwner = false,
}) {
    const [openDropdownId, setOpenDropdownId] = useState(null);
    const [position, setPosition] = useState({ top: 0, left: 0 });
    const [removingRoleKey, setRemovingRoleKey] = useState(null);

    const handleRemoveRole = (employee, item) => {
        if (!employee?.uuid || !item) return;
        const key = `${employee.uuid}:${item.slug || item.name}`;
        if (removingRoleKey === key) return;
        setRemovingRoleKey(key);

        router.post(
            resolveRemoveRoleUrl(employee.uuid),
            {
                role_slug: item.slug || "",
                role_name: item.name || "",
            },
            {
                preserveScroll: true,
                onFinish: () => setRemovingRoleKey(null),
            }
        );
    };

    const handleToggleDropdown = (employeeId, buttonElement) => {
        if (openDropdownId === employeeId) {
            setOpenDropdownId(null);
        } else {
            const rect = buttonElement.getBoundingClientRect();
            const dropdownWidth = 160;
            setPosition({ 
                top: rect.bottom + 5, 
                left: Math.max(0, rect.left - dropdownWidth + 24) 
            });
            setOpenDropdownId(employeeId);
        }
    };

    const handleCloseDropdown = () => {
        setOpenDropdownId(null);
    };

    useEffect(() => {
        const handleClickOutside = (event) => {
            if (openDropdownId && !event.target.closest('.dropdown-container')) {
                setOpenDropdownId(null);
            }
        };
        document.addEventListener("mousedown", handleClickOutside);
        return () => document.removeEventListener("mousedown", handleClickOutside);
    }, [openDropdownId]);

    const getStatusBadge = (status, uuid) => {
        const statusCode = parseInt(status, 10);
        if (statusCode === 1) {
            return (
                <span className="px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300 border border-green-300 dark:border-green-700">
                    Active
                </span>
            );
        } else if (statusCode === 2) {
            return (
                <div className="flex items-center gap-2">
                    <span className="px-2.5 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300 border border-red-300 dark:border-red-700">
                        Rejected
                    </span>
                    <button
                        onClick={() => toggleStatus(uuid, 1)}
                        className="px-2 py-1 text-xs font-medium text-white bg-green-600 hover:bg-green-700 rounded-md shadow-sm transition-all flex items-center gap-1"
                        title="Approve Employee"
                    >
                        Approve
                    </button>
                </div>
            );
        } else {
            return (
                <div className="flex items-center gap-2">
                    <span className="px-2.5 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-300 border border-yellow-300 dark:border-yellow-700">
                        Pending Approval
                    </span>
                    <button
                        onClick={() => toggleStatus(uuid, 1)}
                        className="px-2.5 py-1 text-xs font-medium text-white bg-green-600 hover:bg-green-700 rounded-md shadow-sm transition-all flex items-center gap-1"
                        title="Approve Employee"
                    >
                        <svg className="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2.5">
                            <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        Approve
                    </button>
                </div>
            );
        }
    };

    return (
        <div className="p-[15px]">
            <div className="overflow-x-auto tablebxbg p-[15px] rounded-[15px]">
                <table className="min-w-full text-black rounded-2xl dark:text-white">
                    <thead>
                        <tr className="whitespace-nowrap text-left">
                            <th className="p-3">SR No.</th>
                            <th className="p-3">Photo</th>
                            <th className="p-3">Employee ID</th>
                            <th className="p-3">Full Name</th>
                            <th className="p-3">Email</th>
                            <th className="p-3">Phone</th>
                            {isProjectOwner && <th className="p-3">Company</th>}
                            <th className="p-3">Added By</th>
                            <th className="p-3">Role</th>
                            <th className="p-3">Department</th>
                            <th className="p-3">Designation</th>
                            <th className="p-3">Status</th>
                            <th className="p-3 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {isLoading ? (
                            <tr>
                                <td colSpan={isProjectOwner ? 13 : 12} className="text-center py-10"><Loading /></td>
                            </tr>
                        ) : employees.data.length > 0 ? (
                            employees.data.map((employee, index) => {
                                const member = employee.member || {};
                                const isDropdownOpen = openDropdownId === employee.id;

                                return (
                                    <tr key={employee.id} className="hover:bg-gray-100 dark:hover:bg-[#0a0e25]">
                                        <td className="p-3">{index + 1}</td>
                                        <td className="p-3">
                                            <div
                                                className="relative inline-block group cursor-pointer"
                                                onClick={() => handleAssignRole && handleAssignRole(employee)}
                                                title="Click to Update Photo"
                                            >
                                                <img
                                                    src={member.profile_photo_url || '/images/profileimg.png'}
                                                    alt={member.name || 'Employee'}
                                                    className="w-10 h-10 rounded-full object-cover border border-gray-200 dark:border-gray-700 shadow-sm"
                                                    onError={(e) => {
                                                        e.target.onerror = null;
                                                        e.target.src = '/images/profileimg.png';
                                                    }}
                                                />
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        handleAssignRole && handleAssignRole(employee);
                                                    }}
                                                    className="absolute -bottom-1 -right-1 bg-blue-600 hover:bg-blue-700 text-white p-1 rounded-full border border-white dark:border-gray-800 shadow-md transition-all group-hover:scale-110"
                                                    title="Update Photo"
                                                >
                                                    <FiCamera size={10} />
                                                </button>
                                            </div>
                                        </td>
                                        <td className="p-3 font-medium">{employee.employee_id}</td>
                                        <td className="p-3">{member.name || '-'}</td>
                                        <td className="p-3">{member.email || '-'}</td>
                                        <td className="p-3">{member.phone || '-'}</td>
                                        {isProjectOwner && (
                                            <td className="p-3">
                                                {member.company?.name ? (
                                                    <span className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 border border-blue-200 dark:border-blue-800">
                                                        {member.company.name}
                                                    </span>
                                                ) : member.company_name ? (
                                                    <span className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 border border-blue-200 dark:border-blue-800">
                                                        {member.company_name}
                                                    </span>
                                                ) : (
                                                    <span className="text-gray-400 text-xs">-</span>
                                                )}
                                            </td>
                                        )}
                                        <td className="p-3">
                                            {member.created_by_user ? (
                                                <div>
                                                    <div className="font-medium text-xs text-gray-900 dark:text-gray-100">{member.created_by_user.name}</div>
                                                    {member.created_by_user.role && (
                                                        <div className="text-[10px] text-gray-500 dark:text-gray-400">{member.created_by_user.role}</div>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-gray-400 text-xs">-</span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <div className="flex items-center gap-2">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {(() => {
                                                        const roleItems =
                                                            Array.isArray(member.assigned_role_items) && member.assigned_role_items.length > 0
                                                                ? member.assigned_role_items
                                                                : Array.isArray(member.assigned_role_names) && member.assigned_role_names.length > 0
                                                                    ? member.assigned_role_names.map((rName, rIdx) => ({
                                                                          slug: Array.isArray(member.assigned_roles) ? member.assigned_roles[rIdx] || rName : rName,
                                                                          name: rName,
                                                                          removable: true,
                                                                      }))
                                                                    : [];

                                                        if (roleItems.length === 0) {
                                                            return (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => handleAssignRole && handleAssignRole(employee)}
                                                                    className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300 border border-gray-200 dark:border-gray-700 hover:border-blue-500 transition cursor-pointer"
                                                                    title="Click to Assign or Update Roles"
                                                                >
                                                                    {member.role_name || "Member"}
                                                                </button>
                                                            );
                                                        }

                                                        return roleItems.map((item, rIdx) => {
                                                            const roleKey = `${employee.uuid}:${item.slug || item.name}`;
                                                            const isRemoving = removingRoleKey === roleKey;
                                                            const canRemove = item.removable !== false;

                                                            return (
                                                                <span
                                                                    key={`${item.slug || item.name}-${rIdx}`}
                                                                    className="inline-flex items-center gap-1 pl-2.5 pr-1.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 shadow-sm"
                                                                >
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleAssignRole && handleAssignRole(employee)}
                                                                        className="hover:opacity-80 transition cursor-pointer text-left"
                                                                        title="Click to Assign or Update Roles"
                                                                    >
                                                                        {item.name}
                                                                    </button>
                                                                    {canRemove && (
                                                                        <button
                                                                            type="button"
                                                                            disabled={isRemoving}
                                                                            onClick={(e) => {
                                                                                e.stopPropagation();
                                                                                handleRemoveRole(employee, item);
                                                                            }}
                                                                            className="inline-flex items-center justify-center w-4 h-4 rounded-full text-indigo-600 hover:bg-rose-100 hover:text-rose-700 dark:text-indigo-300 dark:hover:bg-rose-900/60 dark:hover:text-rose-200 transition disabled:opacity-40 cursor-pointer"
                                                                            title={`Remove ${item.name}`}
                                                                            aria-label={`Remove ${item.name}`}
                                                                        >
                                                                            <FiX size={11} />
                                                                        </button>
                                                                    )}
                                                                </span>
                                                            );
                                                        });
                                                    })()}
                                                </div>

                                                <button
                                                    type="button"
                                                    onClick={() => handleAssignRole && handleAssignRole(employee)}
                                                    className="flex shrink-0 items-center justify-center w-6 h-6 rounded-full bg-blue-600 hover:bg-blue-700 text-white shadow-sm transition-all transform hover:scale-105 cursor-pointer"
                                                    title="Assign / Add Role"
                                                >
                                                    <FiPlus size={14} />
                                                </button>
                                            </div>
                                        </td>
                                        <td className="p-3">{member.single_department || '-'}</td>
                                        <td className="p-3">{member.single_designation || '-'}</td>
                                        <td className="p-3">
                                            {getStatusBadge(member.status, employee.uuid)}
                                        </td>
                                        <td className="p-3">
                                            <div className="flex items-center justify-center gap-2 relative dropdown-container">
                                                <button
                                                    type="button"
                                                    onClick={() => handleView && handleView(employee)}
                                                    className="inline-flex items-center justify-center w-6 h-6 rounded-[5px] border border-[#727272] text-[#727272] hover:border-blue-600 hover:text-blue-600 hover:bg-blue-50 dark:text-gray-300 dark:border-gray-500 dark:hover:border-blue-400 dark:hover:text-blue-400 dark:hover:bg-blue-900/30 transition"
                                                    title="View Details"
                                                    aria-label="View Details"
                                                >
                                                    <FiEye size={14} />
                                                </button>
                                                <button onClick={(e) => handleToggleDropdown(employee.id, e.currentTarget)} className="text-sm bg-none text-white p-[0]">
                                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                        <rect x="0.5" y="0.5" width="23" height="23" rx="4.5" stroke="#727272" />
                                                        <path d="M5 13C5.55228 13 6 12.5523 6 12C6 11.4477 5.55228 11 5 11C4.44772 11 4 11.4477 4 12C4 12.5523 4.44772 13 5 13Z" stroke="#727272" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                                        <path d="M11.9004 13C12.4527 13 12.9004 12.5523 12.9004 12C12.9004 11.4477 11.9004 11 10.9004 12C10.9004 12.5523 11.9004 13Z" stroke="#727272" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                                        <path d="M18.8008 13C19.3531 13 19.8008 12.5523 19.8008 12C19.8008 11.4477 19.3531 11 18.8008 11C17.2485 11 17.8008 11.4477 17.8008 12C17.8008 12.5523 18.2485 13 18.8008 13Z" stroke="#727272" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                                    </svg>
                                                </button>

                                                {isDropdownOpen && (
                                                    <div className="fixed min-w-[160px] z-50 px-[10px] py-[8px] dropDown rounded-[8px] shadow-md bg-white border border-gray-200 dark:bg-gray-800 dark:border-gray-700" style={{ top: `${position.top}px`, left: `${position.left}px` }}>
                                                        <ul>
                                                            <li className="p-2 border-b border-b-[#f2f2f2] dark:border-b-gray-700">
                                                                <EmulateUserButton
                                                                    targetType="member"
                                                                    targetId={member?.id}
                                                                    userName={member?.name}
                                                                    className="w-full justify-start text-amber-700 bg-amber-50 hover:bg-amber-100 dark:bg-amber-900/30 dark:text-amber-300"
                                                                />
                                                            </li>

                                                            <li className="flex items-center gap-[5px] p-2 text-[12px] text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-900/30 cursor-pointer border-b border-b-[#f2f2f2] dark:border-b-gray-700 font-medium">
                                                                <button className="flex items-center gap-[8px] w-full" onClick={() => { handleAssignRole && handleAssignRole(employee); handleCloseDropdown(); }}>
                                                                    <svg className="w-[18px]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                                                    </svg>
                                                                    Assign / Update Roles
                                                                </button>
                                                            </li>

                                                            <li className="flex items-center gap-[5px] p-2 text-[12px] text-black dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer border-b border-b-[#f2f2f2] dark:border-b-gray-700">
                                                                <button className="flex items-center gap-[8px] w-full" onClick={() => { handleEdit(employee); handleCloseDropdown(); }}>
                                                                    <svg className="w-[18px]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                                                                        <path d="M16.7574 2.99678L14.7574 4.99678H5V18.9968H19V9.23943L21 7.23943V19.9968C21 20.5491 20.5523 20.9968 20 20.9968H4C3.44772 20.9968 3 20.5491 3 19.9968V3.99678C3 3.4445 3.44772 2.99678 4 2.99678H16.7574ZM20.4853 2.09729L21.8995 3.5115L12.7071 12.7039L11.2954 12.7064L11.2929 11.2897L20.4853 2.09729Z" />
                                                                    </svg>
                                                                    Edit Profile
                                                                </button>
                                                            </li>

                                                            <li className="flex items-center gap-[5px] p-2 text-[12px] text-amber-600 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-900/30 cursor-pointer border-b border-b-[#f2f2f2] dark:border-b-gray-700 font-medium">
                                                                <button className="flex items-center gap-[8px] w-full" onClick={() => { handleOpenPasswordModal && handleOpenPasswordModal(employee); handleCloseDropdown(); }}>
                                                                    <svg className="w-[18px]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                                                    </svg>
                                                                    Change Password
                                                                </button>
                                                            </li>

                                                            {member.status != 1 && (
                                                                <li className="flex items-center gap-[5px] p-2 text-[12px] text-green-700 hover:bg-green-50 cursor-pointer border-b border-b-[#f2f2f2] dark:border-b-gray-700">
                                                                    <button onClick={() => { toggleStatus(employee.uuid, 1); handleCloseDropdown(); }} className="flex items-center gap-[8px] w-full">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" className="w-[18px]" fill="none" stroke="currentColor" strokeWidth="2">
                                                                            <path d="M5 13l4 4L19 7" strokeLinecap="round" strokeLinejoin="round" />
                                                                        </svg>
                                                                        Approve / Activate
                                                                    </button>
                                                                </li>
                                                            )}

                                                            {member.status == 0 && (
                                                                <li className="flex items-center gap-[5px] p-2 text-[12px] text-amber-700 hover:bg-amber-50 cursor-pointer border-b border-b-[#f2f2f2] dark:border-b-gray-700">
                                                                    <button onClick={() => { toggleStatus(employee.uuid, 2); handleCloseDropdown(); }} className="flex items-center gap-[8px] w-full">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" className="w-[18px]" fill="none" stroke="currentColor" strokeWidth="2">
                                                                            <path d="M6 18L18 6M6 6l12 12" strokeLinecap="round" strokeLinejoin="round" />
                                                                        </svg>
                                                                        Reject Registration
                                                                    </button>
                                                                </li>
                                                            )}

                                                            {member.status == 1 && (
                                                                <li className="flex items-center gap-[5px] p-2 text-[12px] text-black dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer border-b border-b-[#f2f2f2] dark:border-b-gray-700">
                                                                    <button onClick={() => { toggleStatus(employee.uuid, 0); handleCloseDropdown(); }} className="flex items-center gap-[8px] w-full">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" className="w-[18px]" fill="none" stroke="currentColor" strokeWidth="1.5">
                                                                            <path d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" strokeLinecap="round" strokeLinejoin="round" />
                                                                        </svg>
                                                                        Deactivate
                                                                    </button>
                                                                </li>
                                                            )}

                                                            <DeleteActionButton
                                                                resourceType="employee"
                                                                resourceId={employee.id || employee.uuid}
                                                                resourceName={member.name || `Employee #${employee.employee_id}`}
                                                                onDelete={() => { handleDelete(employee.uuid); handleCloseDropdown(); }}
                                                                asDropdownItem={true}
                                                            />
                                                        </ul>
                                                    </div>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })
                        ) : (
                            <tr>
                                <td colSpan={isProjectOwner ? 13 : 12} className="p-0">
                                    <NoData message="No Employees found" iconSize={48} className="w-full" />
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
