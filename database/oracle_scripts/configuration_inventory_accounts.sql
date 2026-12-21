-- Run as the owner of TBL_DEFI_CONFIGURATION_BRANCHES in Toad (Execute as Script / F5).
-- Run BEFORE deploying the configuration form/controller changes.
-- Oracle DDL commits automatically. Existing rows/accounts are not modified.
-- New columns are nullable and have no default. Rerunning skips existing columns.
SET SERVEROUTPUT ON;

DECLARE
    v_type VARCHAR2(128);
    v_data_type VARCHAR2(128);
    v_precision NUMBER;
    v_scale NUMBER;
    v_length NUMBER;
    v_char_length NUMBER;
    v_char_used VARCHAR2(1);
    v_count NUMBER;
    v_columns VARCHAR2(4000);
    v_names SYS.ODCIVARCHAR2LIST := SYS.ODCIVARCHAR2LIST(
        'STK_ADJUST_DEBIT_AC', 'STK_ADJUST_CREDIT_AC',
        'STK_OPENING_DEBIT_AC', 'STK_OPENING_CREDIT_AC',
        'DAMAGE_ITEM_DEBIT_AC', 'DAMAGE_ITEM_CREDIT_AC',
        'PROD_CONS_DEBIT_AC', 'PROD_CONS_CREDIT_AC',
        'RECIPE_DEBIT_AC', 'RECIPE_CREDIT_AC'
    );
BEGIN
    -- Match the existing branch account ID storage type rather than guessing precision.
    SELECT data_type, data_precision, data_scale, data_length, char_length, char_used
      INTO v_data_type, v_precision, v_scale, v_length, v_char_length, v_char_used
      FROM user_tab_columns
     WHERE table_name = 'TBL_DEFI_CONFIGURATION_BRANCHES'
       AND column_name = 'STOCK_TRANSFER_STOCK';

    IF v_data_type = 'NUMBER' THEN
        v_type := 'NUMBER';
        IF v_precision IS NOT NULL THEN
            v_type := 'NUMBER(' || v_precision || ',' || NVL(v_scale, 0) || ')';
        ELSIF v_scale IS NOT NULL THEN
            v_type := 'NUMBER(*,' || v_scale || ')';
        END IF;
    ELSIF v_data_type IN ('VARCHAR2', 'CHAR') THEN
        IF v_char_used = 'C' THEN
            v_type := v_data_type || '(' || v_char_length || ' CHAR)';
        ELSE
            v_type := v_data_type || '(' || v_length || ' BYTE)';
        END IF;
    ELSE
        RAISE_APPLICATION_ERROR(-20001, 'Unsupported source datatype: ' || v_data_type || '. Share table structure before proceeding.');
    END IF;

    FOR i IN 1 .. v_names.COUNT LOOP
        SELECT COUNT(*) INTO v_count FROM user_tab_columns
         WHERE table_name = 'TBL_DEFI_CONFIGURATION_BRANCHES'
           AND column_name = v_names(i);
        IF v_count = 0 THEN
            IF v_columns IS NOT NULL THEN
                v_columns := v_columns || ', ';
            END IF;
            v_columns := v_columns || v_names(i) || ' ' || v_type || ' NULL';
        ELSE
            DBMS_OUTPUT.PUT_LINE('Already exists (unchanged): ' || v_names(i));
        END IF;
    END LOOP;

    IF v_columns IS NOT NULL THEN
        EXECUTE IMMEDIATE 'ALTER TABLE TBL_DEFI_CONFIGURATION_BRANCHES ADD (' || v_columns || ')';
        DBMS_OUTPUT.PUT_LINE('Missing inventory account columns added with datatype ' || v_type);
    ELSE
        DBMS_OUTPUT.PUT_LINE('All 10 columns already exist. No changes made.');
    END IF;
END;
/

-- Verify all 10 columns and compare their datatype with the source account column.
SELECT column_name, data_type, data_precision, data_scale,
       data_length, char_length, char_used, nullable
  FROM user_tab_columns
 WHERE table_name = 'TBL_DEFI_CONFIGURATION_BRANCHES'
   AND column_name IN (
       'STOCK_TRANSFER_STOCK',
       'STK_ADJUST_DEBIT_AC', 'STK_ADJUST_CREDIT_AC',
       'STK_OPENING_DEBIT_AC', 'STK_OPENING_CREDIT_AC',
       'DAMAGE_ITEM_DEBIT_AC', 'DAMAGE_ITEM_CREDIT_AC',
       'PROD_CONS_DEBIT_AC', 'PROD_CONS_CREDIT_AC',
       'RECIPE_DEBIT_AC', 'RECIPE_CREDIT_AC'
   )
 ORDER BY column_id;
