import Modal from "@/Components/Modal";
import {
    FiUser,
    FiBriefcase,
    FiCreditCard,
    FiMapPin,
    FiCheckCircle,
    FiEdit2,
} from "react-icons/fi";

const formatDate = (value, includeTime = false) => {
    if (!value) return "-";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return String(value);

    const day = String(date.getDate()).padStart(2, "0");
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const year = date.getFullYear();

    if (!includeTime) {
        return `${day}/${month}/${year}`;
    }

    const time = date.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
    return `${day}/${month}/${year}, ${time}`;
};

const formatList = (value, fallback) => {
    if (Array.isArray(value) && value.length > 0) {
        return value.filter(Boolean).join(", ");
    }
    if (typeof value === "string" && value.trim() !== "") {
        return value;
    }
    return fallback || "-";
};

const capitalize = (value) => {
    if (!value) return "-";
    const str = String(value).replace(/_/g, " ");
    return str.charAt(0).toUpperCase() + str.slice(1);
};

function DetailItem({ label, value, mono = false, fullWidth = false }) {
    return (
        <div className={fullWidth ? "sm:col-span-2 lg:col-span-3" : ""}>
            <dt className="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                {label}
            </dt>
            <dd
                className={`mt-1 text-sm font-medium text-gray-900 dark:text-gray-100 break-words ${
                    mono ? "font-mono" : ""
                }`}
            >
                {value || "-"}
            </dd>
        </div>
    );
}

function DetailSection({ icon: Icon, title, children }) {
    return (
        <section className="rounded-xl border border-gray-200 dark:border-gray-700/80 bg-gray-50/70 dark:bg-gray-800/40 p-4">
            <h3 className="flex items-center gap-2 text-sm font-semibold text-gray-800 dark:text-gray-100 pb-3 mb-3 border-b border-gray-200 dark:border-gray-700/80">
                <Icon className="w-4 h-4 text-blue-600 dark:text-blue-400 shrink-0" />
                <span>{title}</span>
            </h3>
            <dl className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-4">
                {children}
            </dl>
        </section>
    );
}

function StatusBadge({ status }) {
    const code = parseInt(status, 10);
    if (code === 1) {
        return (
            <span className="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300 border border-green-300 dark:border-green-700">
                Active
            </span>
        );
    }
    if (code === 2) {
        return (
            <span className="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300 border border-red-300 dark:border-red-700">
                Rejected
            </span>
        );
    }
    return (
        <span className="px-2.5 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-300 border border-yellow-300 dark:border-yellow-700">
            Pending Approval
        </span>
    );
}

/**
 * Modal displaying full profile, work, KYC, location, and approval details for an employee.
 */
export default function EmployeeViewModal({
    isOpen,
    onClose,
    employee,
    onEdit,
}) {
    const member = employee?.member || {};
    const photoUrl =
        member.profile_photo_url ||
        employee?.profile_photo_url ||
        "/images/profileimg.png";

    const rolesList =
        Array.isArray(member.assigned_role_names) && member.assigned_role_names.length > 0
            ? member.assigned_role_names
            : [member.role_name || "Member"];

    const companyName = member.company?.name || member.company_name || "-";
    const departmentDisplay = formatList(member.departments, member.single_department);
    const designationDisplay = formatList(member.designation, member.single_designation);
    const addedByDisplay = member.created_by_user
        ? `${member.created_by_user.name}${
              member.created_by_user.role ? ` (${member.created_by_user.role})` : ""
          }`
        : "-";
    const dobDisplay = member.dob
        ? `${formatDate(member.dob)}${
              member.current_age ? ` (${member.current_age} yrs)` : ""
          }`
        : "-";

    return (
        <Modal
            show={isOpen}
            onClose={onClose}
            maxWidth="4xl"
            topCloseButton={true}
            handleTopClose={onClose}
        >
            <div className="p-2 md:p-4 dark:bg-slate-900">
                <div className="flex items-center justify-between gap-3 mb-5 pr-8">
                    <h2 className="text-xl font-bold text-gray-900 dark:text-white">
                        Employee Details
                    </h2>
                    {employee?.employee_id && (
                        <span className="text-xs sm:text-sm font-semibold text-blue-600 dark:text-blue-300 bg-blue-50 dark:bg-blue-900/30 px-3 py-1 rounded-full border border-blue-200 dark:border-blue-800">
                            {employee.employee_id}
                        </span>
                    )}
                </div>

                {employee && (
                    <div className="space-y-5">
                        {/* Profile Summary Header */}
                        <div className="flex flex-col sm:flex-row items-center sm:items-start gap-4 p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800/60 shadow-sm">
                            <img
                                src={photoUrl}
                                alt={member.name || "Employee"}
                                className="w-20 h-20 rounded-full object-cover border-2 border-blue-100 dark:border-gray-700 shadow-sm shrink-0"
                                onError={(e) => {
                                    e.target.onerror = null;
                                    e.target.src = "/images/profileimg.png";
                                }}
                            />
                            <div className="flex-1 text-center sm:text-left min-w-0">
                                <div className="flex flex-wrap items-center justify-center sm:justify-start gap-2.5">
                                    <h3 className="text-lg font-bold text-gray-900 dark:text-white truncate">
                                        {member.name || "-"}
                                    </h3>
                                    <StatusBadge status={member.status} />
                                </div>
                                <p className="text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                                    {designationDisplay !== "-" ? designationDisplay : "Employee"}
                                    {departmentDisplay !== "-" ? ` • ${departmentDisplay}` : ""}
                                    {companyName !== "-" ? ` • ${companyName}` : ""}
                                </p>
                                <div className="flex flex-wrap items-center justify-center sm:justify-start gap-1.5 mt-2.5">
                                    {rolesList.map((roleName, idx) => (
                                        <span
                                            key={`${roleName}-${idx}`}
                                            className="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800"
                                        >
                                            {roleName}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </div>

                        {/* Personal & Contact Information */}
                        <DetailSection icon={FiUser} title="Personal & Contact Information">
                            <DetailItem label="Full Name" value={member.name} />
                            <DetailItem label="Employee ID" value={employee.employee_id} mono />
                            <DetailItem label="Username" value={member.username} />
                            <DetailItem label="Email Address" value={member.email} />
                            <DetailItem label="Phone Number" value={member.phone} />
                            <DetailItem label="Alternate Number" value={employee.alternate_number} />
                            <DetailItem label="Gender" value={capitalize(member.gender)} />
                            <DetailItem label="Date of Birth" value={dobDisplay} />
                        </DetailSection>

                        {/* Work & Organization Details */}
                        <DetailSection icon={FiBriefcase} title="Work & Organization">
                            <DetailItem label="Company" value={companyName} />
                            <DetailItem label="Department" value={departmentDisplay} />
                            <DetailItem label="Designation" value={designationDisplay} />
                            <DetailItem label="Assigned Roles" value={rolesList.join(", ")} />
                            <DetailItem label="Added By" value={addedByDisplay} />
                            <DetailItem
                                label="Registration Source"
                                value={capitalize(member.registration_source)}
                            />
                        </DetailSection>

                        {/* KYC & Identity */}
                        <DetailSection icon={FiCreditCard} title="Identity & KYC">
                            <DetailItem label="Aadhaar Number" value={employee.aadhaar_number} mono />
                            <DetailItem label="PAN Number" value={employee.pan_number} mono />
                        </DetailSection>

                        {/* Location & Address */}
                        <DetailSection icon={FiMapPin} title="Location & Address">
                            <DetailItem label="City" value={member.city} />
                            <DetailItem label="State" value={member.state} />
                            <DetailItem
                                label="Current Address"
                                value={member.current_address}
                                fullWidth
                            />
                        </DetailSection>

                        {/* Approval & Audit Trail */}
                        <DetailSection icon={FiCheckCircle} title="Approval & Audit Details">
                            <DetailItem label="Approved By" value={member.approved_by_name} />
                            <DetailItem
                                label="Approved At"
                                value={formatDate(member.approved_at, true)}
                            />
                            <DetailItem
                                label="Rejected At"
                                value={formatDate(member.rejected_at, true)}
                            />
                            <DetailItem
                                label="Created At"
                                value={formatDate(employee.created_at || member.created_at, true)}
                            />
                            <DetailItem
                                label="Last Updated"
                                value={formatDate(employee.updated_at || member.updated_at, true)}
                            />
                            {member.approval_remark && (
                                <DetailItem
                                    label="Approval Remark"
                                    value={member.approval_remark}
                                    fullWidth
                                />
                            )}
                        </DetailSection>

                        {/* Modal Footer */}
                        <div className="flex justify-end gap-3 pt-2 border-t border-gray-200 dark:border-gray-700">
                            {onEdit && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        onClose();
                                        onEdit(employee);
                                    }}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-900/30 hover:bg-blue-100 dark:hover:bg-blue-900/50 border border-blue-200 dark:border-blue-800 rounded-lg transition"
                                >
                                    <FiEdit2 className="w-4 h-4" />
                                    Edit Profile
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={onClose}
                                className="px-5 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg transition"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </Modal>
    );
}
