let activeCompanyId: string | null = null;

export function setActiveCompanyId(companyId: number | null): void {
  activeCompanyId = companyId === null ? null : String(companyId);
}

export function getActiveCompanyId(): string | null {
  return activeCompanyId;
}
