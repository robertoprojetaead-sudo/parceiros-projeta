export type PartnerStatus = 'active' | 'inactive';

export type Segment = {
    id: number;
    name: string;
    partners_count?: number;
    created_at: string;
    updated_at: string;
};

export type Partner = {
    id: number;
    name: string;
    company_name: string;
    cnpj: string;
    email: string;
    phone: string | null;
    notify_email: string | null;
    description: string | null;
    status: PartnerStatus;
    courses_count?: number;
    segments?: Segment[];
    created_at: string;
    updated_at: string;
};

export type CourseType = {
    id: number;
    name: string;
    courses_count?: number;
    created_at: string;
    updated_at: string;
};

export type ChargeType = 'single' | 'monthly';

export type BillingModality = {
    id: number;
    name: string;
    charge_type: ChargeType | null;
    courses_count?: number;
    created_at: string;
    updated_at: string;
};

export type CourseOption = {
    id: number;
    name: string;
    partner?: { id: number; name: string };
    billing_modality?: {
        id: number;
        name: string;
        charge_type: ChargeType | null;
    };
};

export type SchoolClassStatus = 'planned' | 'in_progress' | 'completed';

export type SchoolClass = {
    id: number;
    course_id: number;
    name: string;
    code: string | null;
    start_date: string | null;
    expected_end_date: string | null;
    actual_end_date: string | null;
    duration_months: number | null;
    status: SchoolClassStatus;
    course?: CourseOption;
    enrollments_count?: number;
    enrollments?: Enrollment[];
    charges?: Charge[];
    ready_to_complete?: boolean;
    created_at: string;
    updated_at: string;
};

export type Course = {
    id: number;
    partner_id: number;
    course_type_id: number;
    billing_modality_id: number;
    name: string;
    workload_hours: number;
    coordinator_name: string | null;
    total_value: string;
    certification_percentage: string;
    partner?: CourseOption;
    course_type?: CourseOption;
    billing_modality?: CourseOption;
    school_classes_count?: number;
    created_at: string;
    updated_at: string;
};

export type Student = {
    id: number;
    full_name: string;
    birth_date: string | null;
    cpf: string;
    rg: string | null;
    birthplace: string | null;
    phone: string | null;
    email: string | null;
    address_street: string | null;
    address_number: string | null;
    address_complement: string | null;
    address_neighborhood: string | null;
    address_city: string | null;
    address_state: string | null;
    address_zipcode: string | null;
    enrollments_count?: number;
    enrollments?: Enrollment[];
    created_at: string;
    updated_at: string;
};

export type EnrollmentStatus =
    'active' | 'graduating' | 'dropped_out' | 'on_hold';

export type SchoolClassOption = {
    id: number;
    name: string;
    course_id: number;
    course?: CourseOption;
};

export type Enrollment = {
    id: number;
    student_id: number;
    school_class_id: number;
    enrollment_date: string;
    payment_method: string | null;
    status: EnrollmentStatus;
    school_class?: SchoolClassOption;
    student?: Pick<Student, 'id' | 'full_name'>;
    certificate?: Certificate | null;
    charges?: Charge[];
    group_charges?: Charge[];
    created_at: string;
    updated_at: string;
};

export type EnrollmentOption = {
    id: number;
    student?: { id: number; full_name: string };
    school_class?: { id: number; name: string; course?: CourseOption };
};

export type CertificateStatus = 'requested' | 'issued' | 'cancelled';

export type Certificate = {
    id: number;
    enrollment_id: number;
    status: CertificateStatus;
    requested_at: string;
    issued_at: string | null;
    file_path: string | null;
    student_name_snapshot: string | null;
    course_name_snapshot: string | null;
    workload_hours_snapshot: number | null;
    coordinator_name_snapshot: string | null;
    enrollment?: EnrollmentOption;
    created_at: string;
    updated_at: string;
};

export type ChargeAsaasStatus = 'pending' | 'paid' | 'overdue' | 'cancelled';

export type PartnerOption = { id: number; name: string };

export type ChargeHistoryAction = 'edited' | 'cancelled' | 'recalculated';

export type ChargeHistory = {
    id: number;
    charge_id: number;
    user_id: number | null;
    action: ChargeHistoryAction;
    previous_charged_value: string | null;
    previous_due_date: string | null;
    note: string | null;
    user?: { id: number; name: string };
    created_at: string;
    updated_at: string;
};

/** Linha de uma turma dentro do boleto mensal único da instituição. */
export type ChargeItem = {
    id: number;
    charge_id: number;
    course_id: number;
    school_class_id: number;
    month_index: number;
    is_final: boolean;
    course_total_value: string;
    applied_percentage: string;
    duration_months: number;
    per_student_value: string;
    active_count: number;
    entries_count: number;
    exits_count: number;
    on_hold_exits_count: number;
    installment_amount: string;
    settlement_amount: string;
    amount: string;
    course?: CourseOption;
    school_class?: SchoolClassOption;
    charge?: Charge;
};

export type Charge = {
    id: number;
    partner_id: number;
    /** Nulo no boleto mensal único da instituição (soma vários cursos). */
    course_id: number | null;
    school_class_id: number | null;
    enrollment_id: number | null;
    type: ChargeType;
    reference_month: string | null;
    base_value: string;
    applied_percentage: string;
    charged_value: string;
    due_date: string | null;
    asaas_charge_id: string | null;
    boleto_url: string | null;
    asaas_description?: string | null;
    report_sent_at?: string | null;
    asaas_status: ChargeAsaasStatus;
    created_by: number | null;
    active_count?: number | null;
    settlement_amount?: string;
    previous_charged_value?: string | null;
    previous_active_count?: number | null;
    /** Preenchido = boleto retido pela regra de variação, não enviado ao Asaas. */
    held_at?: string | null;
    hold_reasons?: string[] | null;
    released_at?: string | null;
    released_by?: { id: number; name: string } | null;
    items?: ChargeItem[];
    partner?: PartnerOption;
    course?: CourseOption;
    school_class?: SchoolClassOption;
    enrollment?: EnrollmentOption;
    /** Só populado em cobranças em GRUPO (geradas em lote). */
    enrollments?: EnrollmentOption[];
    histories?: ChargeHistory[];
    created_at: string;
    updated_at: string;
};
