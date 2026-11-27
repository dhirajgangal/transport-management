# FASTag Reconciliation Contract (Phase 6.2B prep)

`FastagReconciliationContract` / `gps_reconciliation_links` prepared in 6.2A. **Auto-reconcile disabled.**

Future imports/API rows match against:

1. Individual manual tolls  
2. Trip aggregates  
3. Daily aggregates  
4. Direct online toll payments  

Example: manual trip aggregate ₹1360 must absorb 350+420+280+310 without posting another ₹1360 expense.

Equal amounts alone are insufficient. Ambiguous matches stay `pending_review`.

GPS proximity cannot prove deduction (`GpsTollMatchingContract`).
