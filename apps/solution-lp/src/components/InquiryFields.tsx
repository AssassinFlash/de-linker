import type { SiteCopy } from "../data/copy";
import type { CountryCode } from "../data/systems";
import type { EditInquiry, LeadFormState } from "../inquiryDraft";

type FieldProps = {
	id: string;
	form: LeadFormState;
	setForm: EditInquiry;
	t: SiteCopy;
	className: string;
};

export function InquiryName({
	id,
	form,
	setForm,
	t,
	className,
	required = false,
}: FieldProps & { required?: boolean }) {
	return (
		<div className="flex min-w-0 flex-col justify-between">
			<label
				htmlFor={id}
				className="mb-2 block text-sm font-semibold leading-snug"
			>
				{required
					? t.form.nameLabel
					: t.langCode === "de"
						? "Name / Unternehmen (optional)"
						: "Name / company (optional)"}
			</label>
			<input
				id={id}
				type="text"
				disabled={form.pending}
				value={form.name}
				onChange={(e) =>
					setForm((p) => ({ ...p, name: e.target.value, error: "" }))
				}
				placeholder={t.form.namePh}
				className={className}
				required={required}
			/>
		</div>
	);
}

export function InquiryCountry({
	id,
	form,
	setForm,
	t,
	className,
	label,
}: FieldProps & { label: string }) {
	return (
		<div className="flex min-w-0 flex-col justify-between">
			<label
				htmlFor={id}
				className="mb-2 block text-sm font-semibold leading-snug"
			>
				{label}
			</label>
			<select
				disabled={form.pending}
				id={id}
				value={form.country}
				onChange={(e) =>
					setForm((p) => ({ ...p, country: e.target.value as CountryCode }))
				}
				className={className}
			>
				{t.form.countries.map((c) => (
					<option key={c.code} value={c.code} className="text-stone-900">
						{c.label}
					</option>
				))}
			</select>
		</div>
	);
}
